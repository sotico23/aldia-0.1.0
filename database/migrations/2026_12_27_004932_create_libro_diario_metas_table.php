<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libro_diario_metas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->index();
            $table->string('nombre', 150);
            $table->unsignedBigInteger('monto_objetivo');
            $table->date('fecha_limite');
            $table->string('prioridad', 10)->default('media');
            $table->string('categoria', 100)->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'fecha_limite']);
            $table->index(['owner_id', 'prioridad']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_diario_metas');
    }
};
