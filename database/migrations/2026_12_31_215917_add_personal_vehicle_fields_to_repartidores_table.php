<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repartidores', function (Blueprint $table) {
            $table->string('vehiculo_marca', 100)->nullable()->after('vehiculo_tipo');
            $table->string('vehiculo_modelo', 100)->nullable()->after('vehiculo_marca');
            $table->unsignedSmallInteger('vehiculo_anio')->nullable()->after('vehiculo_modelo');
            $table->string('vehiculo_color', 50)->nullable()->after('vehiculo_anio');
            $table->string('vehiculo_patente', 20)->nullable()->after('vehiculo_color');
            $table->decimal('vehiculo_capacidad_carga', 10, 2)->nullable()->after('vehiculo_patente');
            $table->json('vehiculo_fotos')->nullable()->after('vehiculo_capacidad_carga');
        });
    }

    public function down(): void
    {
        Schema::table('repartidores', function (Blueprint $table) {
            $table->dropColumn([
                'vehiculo_marca',
                'vehiculo_modelo',
                'vehiculo_anio',
                'vehiculo_color',
                'vehiculo_patente',
                'vehiculo_capacidad_carga',
                'vehiculo_fotos',
            ]);
        });
    }
};
