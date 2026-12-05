<?php

namespace Database\Seeders;

use App\Models\SubscriptionCoupon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SubscriptionCouponSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        SubscriptionCoupon::firstOrCreate(
            ['code' => 'EJEMPLO-30-DIAS'],
            ['days' => 30, 'active' => false],
        );
    }
}
