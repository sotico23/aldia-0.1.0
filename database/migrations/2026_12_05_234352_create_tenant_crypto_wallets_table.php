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
        Schema::create('tenant_crypto_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('wallet_name', 100);
            $table->string('currency', 30);
            $table->string('network', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('pay_id', 120)->nullable();
            $table->string('holder_label', 120)->nullable();
            $table->string('qr_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_binance_pay')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['owner_id', 'is_active', 'is_binance_pay']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_crypto_wallets');
    }
};
