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
}
