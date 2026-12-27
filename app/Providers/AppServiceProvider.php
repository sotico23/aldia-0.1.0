<?php

namespace App\Providers;

use App\Events\LowStock;
use App\Events\MailConfigErrorOccurred;
use App\Events\OrderStatusChanged;
use App\Events\PaymentSuccessful;
use App\Events\PedidoCreado;
use App\Events\SaleCancelled;
use App\Events\SaleCompleted;
use App\Events\SaleRefunded;
use App\Events\SubscriptionExpired;
use App\Events\SubscriptionRenewed;
use App\Events\WebhookReceived;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureTrialAccess;
use App\Listeners\HandleSubscriptionExpired;
use App\Listeners\HandleSubscriptionRenewed;
use App\Listeners\LogMailConfigError;
use App\Listeners\LogWebhookReceived;
use App\Listeners\NotifyLowStock;
use App\Listeners\SendOrderStatusChangedNotification;
use App\Listeners\SendPaymentSuccessfulNotification;
use App\Listeners\SendPedidoCreadoBuyerNotification;
use App\Listeners\WalletSaleListener;
use App\Models\Conversacion;
use App\Models\Conversation;
use App\Models\Mensaje;
use App\Models\MensajeConversacion;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Pedido;
use App\Models\Venta;
use App\Models\WebSetting;
use App\Observers\ConversacionObserver;
use App\Observers\ConversationObserver;
use App\Observers\MensajeConversacionObserver;
use App\Observers\MensajeObserver;
use App\Observers\MessageObserver;
use App\Observers\NotificationBroadcastObserver;
use App\Observers\PedidoEntregaObserver;
use App\Observers\PedidoPushObserver;
use App\Observers\WalletSaleObserver;
use App\Policies\PedidoRecibidoPolicy;
use App\Support\AgentContext;
use App\Support\ShopAuthSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Telegram\Provider as TelegramProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([CheckPermission::class, EnsureTrialAccess::class]);

        $this->configureDefaults();

        $this->configureRateLimiting();

        $this->registerObservers();

        $this->registerEventListeners();

        Event::listen(function (Login $event) {
            $hash = hash('sha256', $event->user->email);
            Log::info("AUDIT - El usuario {$hash} ha iniciado sesión.");
        });

        Event::listen(function (Logout $event) {
            $hash = $event->user ? hash('sha256', $event->user->email) : 'Desconocido';
            Log::info("AUDIT - El usuario {$hash} ha cerrado sesión.");
        });

        Event::listen(function (Registered $event) {
            $hash = hash('sha256', $event->user->email);
            Log::info("AUDIT - Nuevo usuario registrado: {$hash}.");
        });

        // Override OAuth config from database settings (if available)
        $this->overrideOAuthConfig();
        ShopAuthSettings::applyOAuth();

        // Register the Telegram login provider (community Socialite provider)
        Event::listen(SocialiteWasCalled::class, function (SocialiteWasCalled $event) {
            $event->extendSocialite('telegram', TelegramProvider::class);
        });

        // Super Admin and Master bypass all permission checks
        Gate::before(function ($user, $ability) {
            if ($user->hasRole('Master') || $user->hasRole('Super Admin')) {
                return true;
            }
        });

        // Pulse authorization: Master and Super Admin only
        Gate::define('viewPulse', function ($user) {
            return $user->hasRole('Master') || $user->hasRole('Super Admin');
        });

        // Policy registration for non-standard naming
        Gate::policy(Pedido::class, PedidoRecibidoPolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Model::preventLazyLoading(! app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('imports', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('search', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('messages', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('cupon-validate', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('dashboard', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('bot', function (Request $request) {
            return Limit::perMinute(120)->by($request->header('X-Owner-ID', $request->ip()));
        });

        RateLimiter::for('delivery', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // --- API de agentes de IA y clientes no-browser (app Flutter) ---

        // Lectura de la Tool API (/api/v1/bot/*). Clave por tenant + usuario
        // + IP para que un token noPueda monopolizar el cuota del tenant.
        RateLimiter::for('agent-read', function (Request $request) {
            return Limit::perMinute(120)->by($this->agentRateKey($request));
        });

        // Escritura de la Tool API. Mas restrictiva que la lectura.
        RateLimiter::for('agent-write', function (Request $request) {
            return Limit::perMinute(30)->by($this->agentRateKey($request));
        });

        // Conversaciones con el agente: consume tokens del LLM, por eso es la
        // mas restrictiva de todas.
        RateLimiter::for('agent-chat', function (Request $request) {
            return Limit::perMinute(20)->by($this->agentRateKey($request));
        });

        // Endpoints de autenticacion (login / refresh / 2FA).
        //
        // La clave combina el identificador del cliente (email, PAT o IP) con
        // la IP. No se depende del orden de los middleware: la cabecera
        // Authorization y el body ya estan disponibles en el limiter.
        RateLimiter::for('api-auth', function (Request $request) {
            return Limit::perMinute(10)->by($this->apiAuthRateKey($request));
        });

        // Verificacion en dos pasos: se limita por desafio para evitar
        // fuerza bruta sobre un mismo codigo TOTP.
        RateLimiter::for('two-factor-api', function (Request $request) {
            return Limit::perMinute(5)->by(
                '2fa:'.(string) $request->input('challenge_id').'|'.$request->ip()
            );
        });
    }

    /**
     * Clave de rate limiting para los endpoints de autenticacion.
     */
    private function apiAuthRateKey(Request $request): string
    {
        $email = trim((string) $request->input('email', ''));

        if ($email !== '') {
            return mb_strtolower($email).'|'.$request->ip();
        }

        $token = $request->bearerToken() ?: $request->input('token');

        if (is_string($token) && $token !== '') {
            return 'pat:'.substr(hash('sha256', $token), 0, 16).'|'.$request->ip();
        }

        return 'anon|'.$request->ip();
    }

    /**
     * Clave de rate limiting para la API de agentes.
     *
     * Usa el tenant (X-Owner-ID) y el usuario autenticado cuando estan
     * disponibles; si no, cae a la IP.
     */
    private function agentRateKey(Request $request): string
    {
        $context = $request->attributes->get('agent_context');

        if ($context instanceof AgentContext) {
            return $context->ownerId.'|'.$context->actingUserId.'|'.$request->ip();
        }

        return $request->header('X-Owner-ID', $request->ip());
    }

    protected function overrideOAuthConfig(): void
    {
        try {
            $settings = WebSetting::getSettings();

            if ($settings && $settings->google_client_id) {
                config([
                    'services.google.client_id' => $settings->google_client_id,
                    'services.google.client_secret' => $settings->google_client_secret,
                    'services.google.redirect' => $settings->google_redirect_uri ?: config('services.google.redirect'),
                ]);
            }

            if ($settings && $settings->facebook_client_id) {
                config([
                    'services.facebook.client_id' => $settings->facebook_client_id,
                    'services.facebook.client_secret' => $settings->facebook_client_secret,
                    'services.facebook.redirect' => $settings->facebook_redirect_uri ?: config('services.facebook.redirect'),
                ]);
            }

            if ($settings && $settings->telegram_login_bot_name) {
                config([
                    'services.telegram.bot' => $settings->telegram_login_bot_name,
                    'services.telegram.client_secret' => $settings->telegram_login_bot_token,
                    'services.telegram.redirect' => $settings->telegram_login_redirect_uri ?: config('services.telegram.redirect'),
                ]);
            }
        } catch (\Throwable $e) {
            // Table might not exist yet during migrations
        }
    }

    protected function registerObservers(): void
    {
        Pedido::observe(PedidoEntregaObserver::class);
        Pedido::observe(PedidoPushObserver::class);
        Venta::observe(WalletSaleObserver::class);
        Conversacion::observe(ConversacionObserver::class);
        Conversation::observe(ConversationObserver::class);
        MensajeConversacion::observe(MensajeConversacionObserver::class);
        Message::observe(MessageObserver::class);
        Mensaje::observe(MensajeObserver::class);
        Notification::observe(NotificationBroadcastObserver::class);
        DatabaseNotification::observe(NotificationBroadcastObserver::class);
    }

    protected function registerEventListeners(): void
    {
        Event::listen(
            PedidoCreado::class,
            SendPedidoCreadoBuyerNotification::class,
        );

        Event::listen(
            PaymentSuccessful::class,
            SendPaymentSuccessfulNotification::class,
        );

        Event::listen(
            MailConfigErrorOccurred::class,
            LogMailConfigError::class,
        );

        Event::listen(
            OrderStatusChanged::class,
            SendOrderStatusChangedNotification::class,
        );

        Event::listen(
            SubscriptionRenewed::class,
            HandleSubscriptionRenewed::class,
        );

        Event::listen(
            SubscriptionExpired::class,
            HandleSubscriptionExpired::class,
        );

        Event::listen(
            LowStock::class,
            NotifyLowStock::class,
        );

        Event::listen(
            WebhookReceived::class,
            LogWebhookReceived::class,
        );

        Event::listen(
            SaleCompleted::class,
            [WalletSaleListener::class, 'handleSaleCompleted'],
        );

        Event::listen(
            SaleCancelled::class,
            [WalletSaleListener::class, 'handleSaleCancelled'],
        );

        Event::listen(
            SaleRefunded::class,
            [WalletSaleListener::class, 'handleSaleRefunded'],
        );
    }
}
