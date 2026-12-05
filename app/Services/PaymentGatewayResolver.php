<?php

namespace App\Services;

use App\Models\PaymentConfig;
use App\Models\PublicProfile;
use App\Models\User;
use App\Scopes\OwnerScope;

class PaymentGatewayResolver
{
    /** @return array<string, array{active: bool, configured: bool, available: bool}> */
    public function states(?PaymentConfig $config): array
    {
        $valid = static fn ($value): bool => filled($value) && $value !== 'PRESET';
        $states = [
            'paypal' => [(bool) $config?->paypal_active, $valid($config?->paypal_client_id) && $valid($config?->paypal_client_secret)],
            'mercadopago' => [(bool) $config?->mercadopago_active, $valid($config?->mercadopago_public_key) && $valid($config?->mercadopago_access_token)],
            'webpay' => [(bool) $config?->is_active, $valid($config?->commerce_code) && $valid($config?->api_key)],
        ];

        return collect($states)->map(fn (array $state): array => [
            'active' => $state[0], 'configured' => $state[1], 'available' => $state[0] && $state[1],
        ])->all();
    }

    /** @return list<string> */
    public function availableForOwner(int $userId): array
    {
        $user = User::withoutGlobalScope(OwnerScope::class)->find($userId);
        if (! $user) {
            return [];
        }
        $ownerId = $user->getOwnerId();
        $own = PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $ownerId)->first();
        $config = PaymentConfig::resolveForOwner($ownerId);
        $available = array_keys(array_filter($this->states($config), fn (array $state): bool => $state['available']));

        if ($config && $config->platform_gateways !== null && ($own?->use_platform_config || $config->owner_id === $ownerId)) {
            $available = array_values(array_intersect($available, $config->platform_gateways));
        }

        if ($own?->use_platform_config && $own->platform_gateways !== null) {
            $available = array_values(array_intersect($available, $own->platform_gateways));
        }

        return $available;
    }

    /**
     * Métodos de pago públicos de una tienda para consumo de la APK.
     * Nunca expone credenciales: solo identificadores, etiquetas y disponibilidad.
     *
     * @return list<array{id: string, label: string, enabled: bool}>
     */
    public function publicMethodsForProfile(PublicProfile $profile): array
    {
        $available = $this->availableForOwner($profile->user_id);

        $methods = [
            'efectivo' => 'Efectivo',
            'transferencia' => 'Transferencia',
            'webpay' => 'Tarjeta de débito / crédito (Webpay)',
            'paypal' => 'PayPal',
            'mercadopago' => 'Mercado Pago',
        ];

        return collect($methods)
            ->map(fn (string $label, string $id): array => [
                'id' => $id,
                'label' => $label,
                'enabled' => in_array($id, ['efectivo', 'transferencia'], true) || in_array($id, $available, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Resuelve el modo y los gateways disponibles para captación de cobros
     * (suscripciones y pagos generales) de la configuración maestra.
     *
     * @return array{
     *     mode: 'single'|'multiple',
     *     default: string|null,
     *     available: list<string>,
     *     states: array<string, array{active: bool, configured: bool, available: bool}>
     * }
     */
    public function captureStates(?PaymentConfig $config): array
    {
        $states = $this->states($config ?? null);
        $mode = $config?->payment_capture_mode === 'multiple' ? 'multiple' : 'single';
        $default = $config?->payment_default_gateway ?? null;

        $available = array_keys(array_filter($states, fn (array $state): bool => $state['available']));

        // Respeta la selección de plataforma del Master si existe
        if ($config && $config->platform_gateways !== null) {
            $available = array_values(array_intersect($available, $config->platform_gateways));
        }

        if (($mode === 'single' || $default !== null) && ! in_array($default, $available, true)) {
            $platformDefault = $config?->platform_default_gateway;
            $default = in_array($platformDefault, $available, true) ? $platformDefault : ($available[0] ?? null);
        }

        return [
            'mode' => $mode,
            'default' => $default,
            'available' => $available,
            'states' => $states,
        ];
    }

    /**
     * Resuelve el gateway de captación a usar para un cobro.
     *
     * - Modo 'single': devuelve el gateway forzado (o el primero disponible).
     * - Modo 'multiple': devuelve el $requested si está disponible, si no el default, si no el primero disponible.
     */
    public function resolveCaptureGateway(
        ?PaymentConfig $config,
        ?string $requested = null,
    ): ?string {
        $capture = $this->captureStates($config);

        if ($capture['mode'] === 'single') {
            return $capture['default'];
        }

        // Modo multiple: el cliente elige
        if ($requested && in_array($requested, $capture['available'], true)) {
            return $requested;
        }

        return $capture['default'] ?? ($capture['available'][0] ?? null);
    }
}
