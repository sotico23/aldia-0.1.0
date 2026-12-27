<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\TelegramAuthException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TelegramAuthService;
use App\Support\ShopAuthSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;

class TelegramAuthController extends Controller
{
    public function __construct(private readonly TelegramAuthService $telegramAuthService) {}

    /**
     * Renders the Telegram Login Widget, or processes the widget callback
     * when Telegram redirected the browser with its signed payload.
     */
    public function redirect(Request $request): RedirectResponse|string
    {
        if ($request->has('hash')) {
            return $this->callback($request);
        }

        try {
            $provider = Socialite::driver('telegram');
            $pending = $request->session()->get('shop_social_login');

            if (($pending['provider'] ?? null) === 'telegram' && $pending['expires_at'] >= now()->getTimestamp()) {
                $provider->redirectUrl(route('telegram.callback', ['shop_state' => $pending['telegram_state']]));
            }

            return $provider->redirect();
        } catch (\Throwable $e) {
            Log::error('Telegram login widget falló', ['message' => $e->getMessage(), 'class' => get_class($e)]);

            return redirect()
                ->route('login')
                ->with('error', 'No se pudo iniciar sesión con Telegram. Inténtalo nuevamente.');
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('shop_social_login');
        if (($pending['provider'] ?? null) === 'telegram' && $pending['expires_at'] >= now()->getTimestamp()) {
            $state = $request->query('shop_state');
            if (! is_string($state) || ! hash_equals($pending['telegram_state'], $state)) {
                abort(403, 'La sesión de Telegram expiró o es inválida.');
            }
        }

        try {
            $payload = $this->telegramAuthService->verify($request);
        } catch (TelegramAuthException $e) {
            Log::warning('Telegram login rechazado', ['reason' => $e->getMessage()]);

            return redirect()
                ->route('login')
                ->with('error', 'No se pudo verificar tu cuenta de Telegram. Inténtalo nuevamente.');
        }

        $existing = User::where('telegram_id', $payload['id'])->first();

        if ($existing) {
            return app(ShopSocialLoginController::class)->finish(request(), 'telegram', $existing);
        }

        if (! ShopAuthSettings::values()['registration_open']) {
            return redirect()->route('login')->with('error', 'El registro de nuevas cuentas está cerrado.');
        }

        if ($payload['email']) {
            if (User::where('email', $payload['email'])->exists()) {
                Log::warning('Telegram login blocked: email already belongs to an existing account', [
                    'email' => $payload['email'],
                ]);

                return redirect()
                    ->route('login')
                    ->with('error', 'Ya existe una cuenta con ese correo electrónico. Inicia sesión con tu contraseña para vincular Telegram.');
            }

            $user = $this->createUserWithEmail($payload);

            return app(ShopSocialLoginController::class)->finish(request(), 'telegram', $user);
        }

        session()->put('telegram_pending', [
            'id' => $payload['id'],
            'name' => $payload['name'],
            'username' => $payload['username'],
            'avatar' => $payload['avatar'],
            'auth_date' => $payload['auth_date'],
        ]);

        return redirect()->route('telegram.email-form');
    }

    /**
     * Telegrams with an email only create a brand-new account. Existing
     * accounts must authenticate first and link Telegram from settings; the
     * payload email is never trusted to take over an existing account.
     */
    protected function createUserWithEmail(array $payload): User
    {
        $user = User::create([
            'name' => $payload['name'] ?? 'Usuario',
            'email' => $payload['email'],
            'password' => Hash::make(Str::random(32)),
            'profile_photo_path' => $payload['avatar'],
            'telegram_id' => $payload['id'],
            'telegram_username' => $payload['username'],
            'creator_id' => null,
            'email_verified_at' => now(),
        ]);

        event(new Registered($user));

        return $user;
    }

    public function showTelegramEmailForm(): Response|RedirectResponse
    {
        if (! session()->has('telegram_pending')) {
            return redirect()
                ->route('login')
                ->with('error', 'Tu sesión de Telegram expiró. Vuelve a intentarlo.');
        }

        return Inertia::render('auth/telegram-email', [
            'pending' => [
                'name' => session()->get('telegram_pending.name'),
            ],
        ]);
    }

    public function completeTelegramEmail(Request $request): RedirectResponse
    {
        $pending = session()->get('telegram_pending');

        if (! $pending) {
            return redirect()
                ->route('login')
                ->with('error', 'Tu sesión de Telegram expiró. Vuelve a intentarlo.');
        }

        abort_unless(ShopAuthSettings::values()['registration_open'], 403);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            return back()->withErrors(['email' => 'Inicia sesión con esa cuenta antes de vincular Telegram.']);
        }

        $user = User::create([
            'name' => $pending['name'] ?? 'Usuario',
            'email' => $validated['email'],
            'password' => Hash::make(Str::random(32)),
            'profile_photo_path' => $pending['avatar'] ?? null,
            'telegram_id' => $pending['id'],
            'telegram_username' => $pending['username'],
            'creator_id' => null,
        ]);

        event(new Registered($user));

        session()->forget('telegram_pending');

        return app(ShopSocialLoginController::class)->finish(request(), 'telegram', $user);
    }
}
