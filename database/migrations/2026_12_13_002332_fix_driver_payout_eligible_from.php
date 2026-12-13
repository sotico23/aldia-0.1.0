<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Corregir el setting driver_payout_eligible_from para que no bloquee
        // los pedidos entregados antes de la migración original.
        // Se establece a una fecha muy antigua (inicio de 2026) para que
        // todos los pedidos entregados hasta ahora sean elegibles para retiro.
        DB::table('settings')->updateOrInsert(
            ['key' => 'driver_payout_eligible_from', 'group' => 'delivery'],
            [
                'value' => '2026-01-01 00:00:00',
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'driver_payout_eligible_from')->delete();
    }
};
