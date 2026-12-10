<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los ítems de pedidos creados desde el checkout del marketplace tomaban
     * el owner_id del comprador en lugar del vendedor, por lo que el vendedor
     * no los veía en "Productos Solicitados". Aquí se alinean con el pedido.
     */
    public function up(): void
    {
        if (! Schema::hasTable('pedido_items') || ! Schema::hasColumn('pedido_items', 'owner_id')) {
            return;
        }

        DB::statement('
            UPDATE pedido_items
            SET owner_id = (SELECT pedidos.owner_id FROM pedidos WHERE pedidos.id = pedido_items.pedido_id)
            WHERE EXISTS (
                SELECT 1 FROM pedidos
                WHERE pedidos.id = pedido_items.pedido_id
                  AND pedidos.owner_id IS NOT NULL
                  AND (pedido_items.owner_id IS NULL OR pedido_items.owner_id <> pedidos.owner_id)
            )
        ');
    }

    public function down(): void
    {
        //
    }
};
