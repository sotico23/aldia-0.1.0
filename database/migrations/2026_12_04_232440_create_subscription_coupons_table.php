<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->unsignedInteger('days');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('subscription_coupon_redemptions', function (Blueprint $table) {
            $table->foreignId('subscription_coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('business_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('days');
            $table->timestamps();

            $table->primary(['subscription_coupon_id', 'business_id'], 'subscription_coupon_business_primary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_coupon_redemptions');
        Schema::dropIfExists('subscription_coupons');
    }
};
