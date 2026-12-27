<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libro_diario_movimientos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->index();
            $table->string('tipo', 20);
            $table->unsignedBigInteger('monto');
            $table->date('fecha');
            $table->string('categoria', 100);
            $table->string('metodo_pago', 80)->nullable();
            $table->string('referencia', 120)->nullable();
            $table->text('nota')->nullable();
            $table->string('estado', 20)->default('confirmado');
            $table->timestamps();

            $table->index(['owner_id', 'fecha']);
            $table->index(['owner_id', 'tipo']);
            $table->index(['owner_id', 'estado']);
            $table->index(['owner_id', 'categoria']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_diario_movimientos');
    }
};
