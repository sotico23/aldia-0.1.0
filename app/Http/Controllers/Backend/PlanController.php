<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\User;
use App\Models\WebSetting;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use App\Services\PaymentGatewayResolver;
use App\Services\SubscriptionPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PlanController extends Controller
{
    public function index(SubscriptionPaymentService $payments, PaymentGatewayResolver $resolver): InertiaResponse
    {
        $settings = WebSetting::getSettings();
        $currency = $settings->default_currency ?? 'CLP';
        $master = User::withoutGlobalScope(OwnerScope::class)
            ->whereHas('roles', fn ($query) => $query->where('name', 'Master'))
            ->first();
        $masterConfig = $master ? PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $master->id)->first() : null;
        $states = $resolver->states($masterConfig);
        $capture = $resolver->captureStates($masterConfig);
        $allowedGateways = array_values(array_filter(
            ['paypal', 'mercadopago', 'webpay'],
            fn (string $gateway): bool => ($states[$gateway]['available'] ?? false)
                && ($masterConfig?->platform_gateways === null || in_array($gateway, $masterConfig->platform_gateways, true))
        ));
        $defaultGateway = $masterConfig?->platform_default_gateway && in_array($masterConfig->platform_default_gateway, $allowedGateways, true)
            ? $masterConfig->platform_default_gateway
            : ($allowedGateways[0] ?? null);
        $ownerId = auth()->user()->getOwnerId();
        $owner = User::withoutGlobalScope(OwnerScope::class)->find($ownerId);
        $trialActive = ($owner?->trial_ends_at !== null && $owner->trial_ends_at->isFuture())
            || Subscription::withoutGlobalScope(BusinessScope::class)->where('business_id', $ownerId)
                ->where('status', 'trial')->where('trial_ends_at', '>', now())->exists();

        return Inertia::render('Backend/Planes/Index', [
            'planes' => array_map(fn (array $plan): array => [...$plan, 'payment_fingerprint' => $payments->fingerprint($plan, $currency)], $this->planesDeConfiguracion($settings)),
            'config' => [
                'subscriptions_active' => (bool) ($settings->subscriptions_active ?? false),
                'default_currency' => $settings->default_currency ?? 'CLP',
                'trial_days' => 15,
                'grace_days' => (int) ($settings->grace_days ?? 0),
                'auto_renewal' => (bool) ($settings->auto_renewal ?? false),
            ],
            'gateway' => $capture['default'] ?? $defaultGateway ?? $this->resolveGateway(),
            'capture_mode' => $capture['mode'],
            'capture_default_gateway' => $capture['default'],
            'trial_used' => $this->trialUsed($ownerId),
            'trial_active' => $trialActive,
            'can_redeem_coupon' => auth()->id() === $ownerId,
            'subscription_expires_at' => Subscription::withoutGlobalScope(BusinessScope::class)
                ->where('business_id', $ownerId)->where('status', 'active')
                ->where('expires_at', '>', now())->max('expires_at'),
            'payment_gateways' => $allowedGateways,
            'default_payment_gateway' => $defaultGateway,
            'pending_payment' => SubscriptionPaymentAttempt::where('business_id', $ownerId)
                ->where('status', 'pending')->latest()->value('reference'),
        ]);
    }

    /**
     * Alta de suscripción usando los planes publicados en el tag "planes" de
     * Configuración de Página de Inicio y las reglas de Pagos Globales.
     */
    public function suscribirse(Request $request, PaymentGatewayResolver $resolver): RedirectResponse
    {
        $settings = WebSetting::getSettings();
        $planes = $this->planesDeConfiguracion($settings);

        if (! (bool) ($settings->subscriptions_active ?? false)) {
            return back()->withErrors([
                'plan' => 'Las suscripciones no están activadas en Configuración de Pagos Globales.',
            ]);
        }

        $validated = $request->validate([
            'plan' => ['required', 'integer', 'min:0', 'max:'.max(0, count($planes) - 1)],
        ]);

        if (! isset($planes[$validated['plan']])) {
            return back()->withErrors(['plan' => 'El plan seleccionado no está disponible.']);
        }

        $plan = $planes[$validated['plan']];
        $nombre = trim((string) ($plan['nombre'] ?? ''));
        if (in_array(Str::lower($nombre), ['gratuito', 'corporativo'], true)) {
            return back()->withErrors([
                'plan' => 'Este plan no requiere suscripción desde el panel.',
            ]);
        }

        $precio = $this->parsePrecio($plan['precio'] ?? '0');
        $slug = Str::slug($nombre) ?: 'plan-personalizado';
        $ownerId = auth()->user()->getOwnerId();

        $master = User::withoutGlobalScope(OwnerScope::class)
            ->whereHas('roles', fn ($query) => $query->where('name', 'Master'))
            ->first();
        $masterConfig = $master ? PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $master->id)->first() : null;
        $capture = $resolver->captureStates($masterConfig);
        $gateway = $capture['default'] ?? $this->resolveGateway();

        DB::transaction(function () use ($ownerId, $slug, $nombre, $precio, $plan, $settings, $gateway): void {
            User::withoutGlobalScope(OwnerScope::class)->whereKey($ownerId)->lockForUpdate()->firstOrFail();

            if ($this->trialUsed($ownerId)) {
                throw ValidationException::withMessages(['plan' => 'Este negocio ya utilizó su prueba gratuita de 15 días.']);
            }

            if (Subscription::withoutGlobalScope(BusinessScope::class)->where('business_id', $ownerId)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['plan' => 'Este negocio ya tiene una suscripción activa.']);
            }

            $planModel = Plan::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $nombre,
                    'price' => $precio,
                    'billing_cycle' => $this->cicloFacturacion($plan['periodo'] ?? ''),
                    'features' => array_values((array) ($plan['caracteristicas'] ?? [])),
                    'active' => true,
                ]
            );

            $trialEndsAt = now()->addDays(15);

            $suscripcion = Subscription::create([
                'business_id' => $ownerId,
                'plan_id' => $planModel->id,
                'gateway' => $gateway,
                'gateway_subscription_id' => null,
                'status' => 'trial',
                'price' => $precio,
                'starts_at' => now(),
                'expires_at' => $trialEndsAt,
                'trial_ends_at' => $trialEndsAt,
                'metadata' => [
                    'nombre_plan' => $nombre,
                    'origen' => 'Configuración de Página de Inicio (planes)',
                    'auto_renewal' => false,
                    'currency' => $settings->default_currency ?? 'CLP',
                    'duration_value' => max(1, (int) ($plan['duracion_valor'] ?? 1)),
                    'duration_unit' => in_array($plan['duracion_unidad'] ?? null, ['days', 'months', 'years'], true)
                        ? $plan['duracion_unidad']
                        : 'months',
                    'permissions' => array_values(array_filter(
                        is_array($plan['permisos'] ?? null) ? $plan['permisos'] : [],
                        'is_string'
                    )),
                ],
            ]);
            $suscripcion->recordHistory('created', [
                'plan' => $nombre,
                'gateway' => $gateway,
                'precio' => $precio,
            ]);
        });

        return back()->with(
            'success',
            "Prueba gratuita de 15 días del plan {$nombre} activada. No se realizó ningún cobro."
        );
    }

    private function trialUsed(int $ownerId): bool
    {
        $owner = User::withoutGlobalScope(OwnerScope::class)->find($ownerId);
        if ($owner?->trial_ends_at !== null) {
            return true;
        }

        return Subscription::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $ownerId)
            ->where(fn ($query) => $query->whereNotNull('trial_ends_at')->orWhere('status', 'trial'))
            ->exists();
    }

    /** @return array<int, array<string, mixed>> */
    private function planesDeConfiguracion(WebSetting $settings): array
    {
        $planes = $settings->planes;

        return is_array($planes) ? array_values($planes) : [];
    }

    /** Pasarela configurada para el tenant (Pagos Globales / PaymentConfig). */
    private function resolveGateway(): string
    {
        $config = PaymentConfig::resolveForOwner(auth()->user()->getOwnerId());

        if ($config === null) {
            return 'manual';
        }
        if ($config->paypal_active) {
            return 'paypal';
        }
        if ($config->mercadopago_active) {
            return 'mercadopago';
        }
        if ($config->is_active) {
            return 'webpay';
        }

        return 'manual';
    }

    private function parsePrecio(mixed $precio): float
    {
        $limpio = preg_replace('/[^\d.,]/', '', (string) $precio) ?? '';
        $limpio = str_replace('.', '', $limpio);
        $limpio = str_replace(',', '.', $limpio);

        return (float) $limpio;
    }

    private function cicloFacturacion(string $periodo): string
    {
        $periodo = Str::lower($periodo);

        if (str_contains($periodo, 'año') || str_contains($periodo, 'ano') || str_contains($periodo, 'year')) {
            return 'yearly';
        }

        return 'monthly';
    }
}
