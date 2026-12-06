<?php

namespace Database\Factories;

use App\Models\TenantCryptoWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantCryptoWallet>
 */
class TenantCryptoWalletFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'wallet_name' => 'Trust Wallet',
            'currency' => 'USDT',
            'network' => 'TRC20',
            'address' => 'T'.fake()->regexify('[A-Za-z0-9]{33}'),
            'pay_id' => null,
            'holder_label' => null,
            'qr_path' => null,
            'notes' => null,
            'is_binance_pay' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
