<?php

namespace Database\Factories;

use App\Models\SubscriptionCoupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionCoupon>
 */
class SubscriptionCouponFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PLAN-########')),
            'days' => 30,
            'active' => true,
        ];
    }
}
