<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 20);
            $table->string('label', 80);
            $table->text('details');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('driver_payouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('owner_id');
            $table->string('driver_name');
            $table->boolean('freelancer');
            $table->unsignedBigInteger('amount');
            $table->string('status', 16)->default('pending');
            $table->text('method');
            $table->uuid('request_key');
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
            $table->index(['freelancer', 'owner_id', 'status']);
        });

        Schema::create('driver_payout_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_payout_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('pedido_id')->index();
            $table->string('order_number');
            $table->unsignedBigInteger('owner_id');
            $table->string('store_name');
            $table->string('origin', 32)->nullable();
            $table->unsignedBigInteger('amount');
            $table->unique(['driver_payout_id', 'pedido_id']);
        });

        DB::table('settings')->insert([
            'key' => 'driver_payout_eligible_from',
            'value' => now()->toDateTimeString(),
            'group' => 'delivery',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'driver_payout_eligible_from')->delete();
        Schema::dropIfExists('driver_payout_items');
        Schema::dropIfExists('driver_payouts');
        Schema::dropIfExists('driver_payment_methods');
    }
};
