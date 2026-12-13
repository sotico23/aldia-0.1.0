<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asignación de vehículos de flota a conductores y repartidores.
 *
 * - `conductores.vehiculo_id`  → vehículo del catálogo `/vehiculos` asignado al conductor.
 * - `repartidores.usa_vehiculo_personal` → el repartidor informa que usará su vehículo propio
 *   y por lo tanto no se le asigna un vehículo de la flota.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conductores', function (Blueprint $table) {
            $table->foreignId('vehiculo_id')
                ->nullable()
                ->after('empleado_id')
                ->constrained('vehiculos')
                ->nullOnDelete();
        });

        Schema::table('repartidores', function (Blueprint $table) {
            $table->boolean('usa_vehiculo_personal')->default(false)->after('vehiculo_id');
        });
    }

    public function down(): void
    {
        Schema::table('conductores', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehiculo_id');
        });

        Schema::table('repartidores', function (Blueprint $table) {
            $table->dropColumn('usa_vehiculo_personal');
        });
    }
};
