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
        Schema::table('store_ad_requests', function (Blueprint $table): void {
            $table->unsignedSmallInteger('requested_days')->change();
            $table->foreignId('package_id')->nullable()->after('public_profile_id')
                ->constrained('store_ad_packages')->nullOnDelete();
            $table->unsignedBigInteger('requested_price')->default(0)->after('requested_days');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_ad_requests', function (Blueprint $table): void {
            $table->dropForeign(['package_id']);
            $table->dropColumn(['package_id', 'requested_price']);
            $table->unsignedTinyInteger('requested_days')->change();
        });
    }
};
