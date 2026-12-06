<?php

namespace Database\Factories;

use App\Models\TenantBankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantBankAccount>
 */
class TenantBankAccountFactory extends Factory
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
            'bank_name' => 'Banco Estado',
            'account_type' => 'Cuenta Vista / RUT',
            'account_number' => fake()->numerify('########'),
            'holder_name' => fake()->name(),
            'holder_rut' => '12.345.678-9',
            'email' => fake()->safeEmail(),
            'currency' => 'CLP',
            'notes' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
