<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ShopAuthSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Features;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\FacebookProvider;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\Response;

class ShopSocialLoginController extends Controller
{
    public const STATE_PREFIX = 'mobile_shop_';

    public const REQUEST_ATTRIBUTE = 'mobile_shop_oauth';

    public function start(Request $request, string $provider): RedirectResponse|Response|string
    {
        abort_unless(ShopAuthSettings::mobileAvailable() && ShopAuthSettings::enabled($provider), 403);

        if ($provider !== 'telegram') {
            return $this->startOAuth($request, $provider);
        }

        $data = $request->validate([
            'challenge' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);

        $request->session()->put('shop_social_login', [
            'provider' => $provider,
            'challenge' => $data['challenge'],
            'telegram_state' => bin2hex(random_bytes(32)),
            'expires_at' => now()->addMinutes(10)->getTimestamp(),
        ]);

        // The Telegram callback normally only accepts guests.
        if (Auth::check()) {
            Auth::logoutCurrentDevice();
            $request->session()->regenerate();
        }

        return redirect()->route('telegram.redirect');
    }

    private function startOAuth(Request $request, string $provider): RedirectResponse
    {
        $request->attributes->set(self::REQUEST_ATTRIBUTE, true);
        $challenge = $request->query('code_challenge');
        $state = $request->query('state');
        if ($challenge === null) {
            $challenge = $request->query('challenge');
            abort_unless(is_string($challenge) && preg_match('/\A[a-f0-9]{64}\z/', $challenge), 422);
            $state = $challenge;
        } else {
            abort_unless($request->query('code_challenge_method') === 'S256'
                && is_string($challenge) && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge)
                && is_string($state) && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $state), 422);
        }

        $oauthState = self::STATE_PREFIX.bin2hex(random_bytes(32));
        $pending = [
            'challenge' => $challenge,
            'state' => $state,
            'callback' => ShopAuthSettings::callback(),
        ];
        try {
            $response = $this->oauthProvider($provider)->stateless()
                ->with(['state' => $oauthState])->redirect();
            Cache::put($this->stateKey($provider, $oauthState), $pending, now()->addMinutes(10));

            return $response;
        } catch (\Exception $exception) {
            Log::warning('No se pudo iniciar OAuth de RedClienteShop', [
                'provider' => $provider, 'class' => $exception::class,
            ]);

            return $this->oauthFailure($pending);
        }
    }

    public function oauthProvider(string $provider): AbstractProvider
    {
        $class = match ($provider) {
            'google' => GoogleProvider::class,
            'facebook' => FacebookProvider::class,
        };

        return Socialite::buildProvider($class, config("services.{$provider}"));
    }

    public function consumeOAuth(string $provider, string $state): array
    {
        abort_unless(preg_match('/\Amobile_shop_[a-f0-9]{64}\z/', $state), 400);
        $key = $this->stateKey($provider, $state);
        $pending = Cache::lock($key.':lock', 10)->get(fn () => Cache::pull($key));
        abort_unless(is_array($pending), 400, 'La sesión de la app expiró.');

        return $pending;
    }

    public function oauthFailure(array $pending): RedirectResponse
    {
        return $this->oauthReturn($pending, ['error' => 'provider_failed']);
    }

    public function finishOAuth(array $pending, User $user): RedirectResponse
    {
        if ($user->is_active === null) {
            $user->refresh();
        }
        if (! $user->is_active || $user->banned_at !== null) {
            return $this->oauthFailure($pending);
        }

        abort_unless(ShopAuthSettings::mobileAvailable() && ShopAuthSettings::callback() === $pending['callback'], 403);
        $code = bin2hex(random_bytes(32));
        Cache::put('shop-login:'.hash('sha256', $code).':'.$pending['challenge'], $user->id, now()->addMinutes(2));

        return $this->oauthReturn($pending, ['code' => $code]);
    }

    private function oauthReturn(array $pending, array $parameters): RedirectResponse
    {
        $callback = $pending['callback'];
        abort_unless($callback !== null && $callback === ShopAuthSettings::callback(), 403);

        return redirect()->away($callback.'?'.http_build_query($parameters + ['state' => $pending['state']]),
            302, ['Cache-Control' => 'no-store']);
    }

    private function stateKey(string $provider, string $state): string
    {
        return 'shop-oauth:'.$provider.':'.hash('sha256', $state);
    }

    public function failure(Request $request, string $provider): ?RedirectResponse
    {
        $pending = $request->session()->get('shop_social_login');
        $callback = ShopAuthSettings::callback();
        if (($pending['provider'] ?? null) !== $provider || $callback === null) {
            return null;
        }

        $request->session()->forget('shop_social_login');

        return redirect()->away($callback.'?'.http_build_query([
            'error' => 'provider_failed',
            'state' => $pending['challenge'],
        ]), 302, ['Cache-Control' => 'no-store']);
    }

    public function finish(Request $request, string $provider, User $user): RedirectResponse
    {
        if ($user->is_active === null) {
            $user->refresh();
        }
        abort_unless($user->is_active && $user->banned_at === null, 403);
        if (($mobile = $this->complete($request, $provider, $user)) !== null) {
            return $mobile;
        }

        if ($user->hasEnabledTwoFactorAuthentication() && Features::enabled(Features::twoFactorAuthentication())) {
            $request->session()->put(['login.id' => $user->id, 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function complete(Request $request, string $provider, User $user): ?RedirectResponse
    {
        $pending = $request->session()->get('shop_social_login');

        if (! $pending || $pending['provider'] !== $provider) {
            return null;
        }

        $request->session()->forget('shop_social_login');
        $callback = ShopAuthSettings::callback();
        if ($pending['expires_at'] < now()->getTimestamp() || $callback === null || ! ShopAuthSettings::mobileAvailable()) {
            return redirect()->route('login')->with('error', 'La sesión de la app expiró o dejó de estar disponible.');
        }

        $code = bin2hex(random_bytes(32));
        $challenge = $pending['challenge'];
        $key = 'shop-login:'.hash('sha256', $code).':'.$challenge;
        Cache::put($key, $user->id, now()->addMinutes(2));

        return redirect()->away($callback.'?'.http_build_query([
            'code' => $code,
            'state' => $challenge,
        ]), 302, ['Cache-Control' => 'no-store']);
    }
}
