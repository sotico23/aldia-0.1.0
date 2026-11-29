<?php

namespace Database\Factories;

use App\Models\PaymentConfig;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPaymentAttempt>
 */
class SubscriptionPaymentAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => fake()->uuid(),
            'business_id' => User::factory(),
            'payment_config_id' => fn (array $attributes) => PaymentConfig::create(['owner_id' => $attributes['business_id']])->id,
            'gateway' => 'paypal',
            'status' => 'pending',
            'amount' => '1000.00',
            'currency' => 'CLP',
            'plan_snapshot' => ['name' => 'Plan de prueba', 'billing_cycle' => 'monthly', 'features' => []],
        ];
    }
}
