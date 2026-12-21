<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('store_ad_packages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('days')->unique();
            $table->unsignedBigInteger('price')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        $now = now();
        DB::table('store_ad_packages')->insert(array_map(
            fn (int $days): array => [
                'days' => $days,
                'price' => 0,
                'is_active' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [1, 3, 5, 7],
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_ad_packages');
    }
};
