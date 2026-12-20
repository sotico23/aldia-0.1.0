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
        Schema::create('store_ad_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('public_profile_id')->nullable()->unique()->constrained('public_profiles')->nullOnDelete();
            $table->dateTime('expires_at')->nullable();
        });
        DB::table('store_ad_slots')->insert([['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_ad_slots');
    }
};
