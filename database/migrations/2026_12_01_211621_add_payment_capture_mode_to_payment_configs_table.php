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
        Schema::table('payment_configs', function (Blueprint $table) {
            // Modo de captación de cobros: 'single' = método único forzado, 'multiple' = ofrecer las habilitadas
            $table->string('payment_capture_mode', 10)->default('single')->after('platform_default_gateway');
            // Método predeterminado para captación cuando el modo es 'multiple'
            $table->string('payment_default_gateway', 20)->nullable()->after('payment_capture_mode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_configs', function (Blueprint $table) {
            $table->dropColumn([
                'payment_capture_mode',
                'payment_default_gateway',
            ]);
        });
    }
};
