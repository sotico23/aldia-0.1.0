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
        Schema::table('ventas', function (Blueprint $table) {
            $table->foreignId('pedido_marketplace_id')->nullable()->unique()->constrained('pedidos')->nullOnDelete();
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('venta_id');
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropUnique(['pedido_marketplace_id']);
            $table->dropConstrainedForeignId('pedido_marketplace_id');
        });
    }
};
