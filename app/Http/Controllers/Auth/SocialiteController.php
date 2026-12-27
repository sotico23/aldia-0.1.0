<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ShopAuthSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;

class SocialiteController extends Controller
{
    public function redirect(string $provider): RedirectResponse|Response|string
    {
        abort_unless(ShopAuthSettings::enabled($provider), 404);

        try {
            return Socialite::driver($provider)->redirect();
        } catch (\Throwable $e) {
            Log::error("Socialite redirect falló para {$provider}", ['class' => get_class($e)]);

            return $this->loginError($provider, 'No se pudo iniciar sesión con '.ucfirst($provider).'. Inténtalo nuevamente.');
        }
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $state = $request->query('state');
        if (is_string($state) && str_starts_with($state, ShopSocialLoginController::STATE_PREFIX)) {
            $request->attributes->set(ShopSocialLoginController::REQUEST_ATTRIBUTE, true);
            $mobile = app(ShopSocialLoginController::class);
            $pending = $mobile->consumeOAuth($provider, $state);
            if (! ShopAuthSettings::enabled($provider) || ! ShopAuthSettings::mobileAvailable() || $request->filled('error')) {
                return $mobile->oauthFailure($pending);
            }

            try {
                return $this->loginWithSocialite($provider, $pending);
            } catch (\Exception $exception) {
                Log::warning('No se pudo completar OAuth de RedClienteShop', [
                    'provider' => $provider, 'class' => $exception::class,
                ]);

                return $mobile->oauthFailure($pending);
            }
        }

        abort_unless(ShopAuthSettings::enabled($provider), 404);

        try {
            return $this->loginWithSocialite($provider);
        } catch (InvalidStateException $e) {
            Log::warning("Socialite callback con state inválido para {$provider}", [
                'class' => get_class($e),
            ]);

            return $this->loginError($provider, 'La sesión de autenticación expiró. Por favor, reintenta iniciar sesión.');
        } catch (\Exception $e) {
            Log::error("Socialite callback falló para {$provider}", [
                'class' => get_class($e),
            ]);

            return $this->loginError($provider, 'No se pudo completar el inicio de sesión con '.ucfirst($provider).'. Inténtalo nuevamente.');
        }
    }

    private function loginError(string $provider, string $message): RedirectResponse
    {
        return app(ShopSocialLoginController::class)->failure(request(), $provider)
            ?? redirect()->route('login')->with('error', $message);
    }

    private function loginWithSocialite(string $provider, ?array $pending = null): RedirectResponse
    {
        $mobile = app(ShopSocialLoginController::class);
        $socialiteUser = $pending === null
            ? Socialite::driver($provider)->user()
            : $mobile->oauthProvider($provider)->stateless()->user();

        $email = $socialiteUser->getEmail();
        $name = $socialiteUser->getName() ?? $socialiteUser->getNickName();
        $avatar = $socialiteUser->getAvatar();

        $verified = $provider !== 'google'
            || ! $socialiteUser instanceof \Laravel\Socialite\Two\User
            || filter_var($socialiteUser->getRaw()['email_verified'] ?? $socialiteUser->getRaw()['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! $email || ! $verified) {
            return $pending !== null ? $mobile->oauthFailure($pending) : $this->loginError($provider, 'No se pudo obtener el correo electrónico de tu cuenta '.ucfirst($provider).'.');
        }

        if (User::where('email', $email)->exists()) {
            Log::warning('Socialite login blocked: email already belongs to an existing account', [
                'provider' => $provider,
                'email' => $email,
            ]);

            return $pending !== null
                ? $mobile->oauthFailure($pending)
                : $this->loginError($provider, 'Ya existe una cuenta con ese correo electrónico. Inicia sesión con tu contraseña para continuar.');
        }

        if (! ShopAuthSettings::values()['registration_open']) {
            return $pending !== null ? $mobile->oauthFailure($pending) : $this->loginError($provider, 'El registro de nuevas cuentas está cerrado.');
        }

        $user = User::create([
            'name' => $name ?? 'Usuario',
            'email' => $email,
            'password' => Hash::make(Str::random(32)),
            'profile_photo_path' => $avatar,
            'creator_id' => null,
            'email_verified_at' => now(),
        ]);

        event(new Registered($user));

        return $pending !== null ? $mobile->finishOAuth($pending, $user) : $mobile->finish(request(), $provider, $user);
    }
}
