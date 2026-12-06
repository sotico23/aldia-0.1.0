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
        Schema::table('dte_documentos', function (Blueprint $table) {
            $table->foreignId('dte_envio_id')->nullable()->constrained('dte_envios')->nullOnDelete();
            $table->unique(['owner_id', 'tipo_documento', 'folio', 'ambiente'], 'dte_documentos_folio_ambiente_unique');
            $table->dropUnique(['owner_id', 'tipo_documento', 'folio']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dte_documentos', function (Blueprint $table) {
            $table->unique(['owner_id', 'tipo_documento', 'folio']);
            $table->dropUnique('dte_documentos_folio_ambiente_unique');
            $table->dropConstrainedForeignId('dte_envio_id');
        });
    }
};
