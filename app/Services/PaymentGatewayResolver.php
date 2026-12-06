<?php

namespace App\Services;

use App\Models\PaymentConfig;
use App\Models\PublicProfile;
use App\Models\TenantBankAccount;
use App\Models\TenantCryptoWallet;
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
     * @return list<array<string, mixed>>
     */
    public function publicMethodsForProfile(PublicProfile $profile): array
    {
        $available = $this->availableForOwner($profile->user_id);
        $details = $this->publicPaymentDetailsForProfile($profile);

        return [
            [
                'id' => 'efectivo',
                'label' => 'Efectivo',
                'enabled' => true,
            ],
            [
                'id' => 'transferencia',
                'label' => 'Transferencia',
                'enabled' => true,
                'bank_accounts' => $details['bank_accounts'],
            ],
            [
                'id' => 'webpay',
                'label' => 'Tarjeta de débito / crédito (Webpay)',
                'enabled' => in_array('webpay', $available, true),
            ],
            [
                'id' => 'paypal',
                'label' => 'PayPal',
                'enabled' => in_array('paypal', $available, true),
            ],
            [
                'id' => 'mercadopago',
                'label' => 'Mercado Pago',
                'enabled' => in_array('mercadopago', $available, true),
            ],
            [
                'id' => 'binance_pay',
                'label' => 'Binance Pay',
                'enabled' => $details['binance_pay'] !== null,
                'binance_pay' => $details['binance_pay'],
            ],
            [
                'id' => 'cripto',
                'label' => 'Criptomonedas',
                'enabled' => $details['crypto_wallets'] !== [],
                'wallets' => $details['crypto_wallets'],
            ],
        ];
    }

    /**
     * Lista ordenada de identificadores de métodos de pago habilitados en tienda web/checkout.
     *
     * @return list<string>
     */
    public function availableStorefrontMethodsForOwner(int $userId): array
    {
        $methods = array_merge(['efectivo', 'transferencia'], $this->availableForOwner($userId));
        $details = $this->publicPaymentDetailsForOwner($userId);

        if ($details['binance_pay'] !== null) {
            $methods[] = 'binance_pay';
        }

        if ($details['crypto_wallets'] !== []) {
            $methods[] = 'cripto';
        }

        return $methods;
    }

    /**
     * @return array{
     *     bank_accounts: list<array<string, mixed>>,
     *     binance_pay: array<string, mixed>|null,
     *     crypto_wallets: list<array<string, mixed>>
     * }
     */
    public function publicPaymentDetailsForProfile(PublicProfile $profile): array
    {
        $ownerId = $this->resolveOwnerId($profile->user_id) ?? $profile->owner_id;

        if (! $ownerId) {
            return [
                'bank_accounts' => [],
                'binance_pay' => null,
                'crypto_wallets' => [],
            ];
        }

        return $this->publicPaymentDetailsForOwnerId((int) $ownerId);
    }

    /**
     * @return array{
     *     bank_accounts: list<array<string, mixed>>,
     *     binance_pay: array<string, mixed>|null,
     *     crypto_wallets: list<array<string, mixed>>
     * }
     */
    public function publicPaymentDetailsForOwner(int $userId): array
    {
        $ownerId = $this->resolveOwnerId($userId);

        if (! $ownerId) {
            return [
                'bank_accounts' => [],
                'binance_pay' => null,
                'crypto_wallets' => [],
            ];
        }

        return $this->publicPaymentDetailsForOwnerId($ownerId);
    }

    /**
     * @return array{
     *     bank_accounts: list<array<string, mixed>>,
     *     binance_pay: array<string, mixed>|null,
     *     crypto_wallets: list<array<string, mixed>>
     * }
     */
    private function publicPaymentDetailsForOwnerId(int $ownerId): array
    {
        $bankAccounts = TenantBankAccount::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (TenantBankAccount $account): array => $account->toPublicArray())
            ->values()
            ->all();

        $wallets = TenantCryptoWallet::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $binancePayModel = $wallets->first(fn (TenantCryptoWallet $wallet): bool => (bool) $wallet->is_binance_pay
            && (filled($wallet->qr_path) || filled($wallet->pay_id) || filled($wallet->address)));

        $cryptoWallets = $wallets
            ->filter(fn (TenantCryptoWallet $wallet): bool => ! $wallet->is_binance_pay
                && (filled($wallet->address) || filled($wallet->qr_path) || filled($wallet->pay_id)))
            ->map(fn (TenantCryptoWallet $wallet): array => $wallet->toPublicArray())
            ->values()
            ->all();

        return [
            'bank_accounts' => $bankAccounts,
            'binance_pay' => $binancePayModel?->toPublicArray(),
            'crypto_wallets' => $cryptoWallets,
        ];
    }

    private function resolveOwnerId(int $userId): ?int
    {
        $user = User::withoutGlobalScope(OwnerScope::class)->find($userId);

        return $user?->getOwnerId();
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
