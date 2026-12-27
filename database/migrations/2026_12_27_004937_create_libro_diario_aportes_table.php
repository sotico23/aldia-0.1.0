<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libro_diario_aportes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->index();
            $table->foreignId('meta_id')->constrained('libro_diario_metas')->cascadeOnDelete();
            $table->foreignId('movimiento_id')->nullable()->constrained('libro_diario_movimientos')->nullOnDelete();
            $table->unsignedBigInteger('monto');
            $table->date('fecha');
            $table->text('nota')->nullable();
            $table->timestamps();

            $table->unique('movimiento_id');
            $table->index(['owner_id', 'meta_id']);
            $table->index(['owner_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_diario_aportes');
    }
};
