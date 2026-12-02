<?php

namespace App\Services;

use App\Models\PaymentConfig;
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

        // Si el modo es single y el default no está disponible, usar el primero disponible
        if ($mode === 'single' && $default && ! in_array($default, $available, true)) {
            $default = $available[0] ?? null;
        }

        // Si el modo es multiple y el default no está disponible, usar el primero disponible
        if ($mode === 'multiple' && $default && ! in_array($default, $available, true)) {
            $default = $available[0] ?? null;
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
