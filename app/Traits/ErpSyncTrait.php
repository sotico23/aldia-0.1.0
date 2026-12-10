<?php

namespace App\Traits;

use App\Exceptions\StockInsufficientException;
use App\Models\Almacen;
use App\Models\Asiento;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Inventario;
use App\Models\InventoryMovement;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tesoreria;
use App\Models\Venta;
use App\Scopes\OwnerScope;
use Illuminate\Support\Facades\DB;

trait ErpSyncTrait
{
    public function syncPedidoToErp(Pedido $pedido): ?Venta
    {
        return DB::transaction(function () use ($pedido): ?Venta {
            $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->lockForUpdate()->findOrFail($pedido->id);
            $perfil = $pedido->pickupStore;
            if ($pedido->estado === 'cancelado' || ! $perfil) {
                return null;
            }

            $existente = $pedido->ventaMarketplaceRegistrada();
            if ($existente) {
                $existente->update([
                    'pedido_marketplace_id' => $pedido->id,
                    'numero' => $existente->numero ?: $pedido->numeroVentaMarketplace(),
                ]);
                $pedido->update(['erp_synced_at' => $pedido->erp_synced_at ?? $existente->created_at ?? now()]);

                return $existente;
            }
            if ($pedido->erp_synced_at) {
                return null;
            }

            $ownerId = $perfil->owner_id;
            $vendedorId = $perfil->user_id;
            $fecha = now();
            $cliente = Cliente::withoutGlobalScope(OwnerScope::class)->firstOrCreate([
                'owner_id' => $ownerId,
                'email' => $pedido->cliente?->email ?? "guest_{$pedido->id}@marketplace.com",
            ], [
                'user_id' => $vendedorId,
                'nombre' => $pedido->nombre_cliente,
                'telefono' => $pedido->telefono_cliente ?? '',
                'direccion' => $pedido->direccion_cliente ?? '',
                'activo' => true,
            ]);

            $venta = Venta::create([
                'pedido_marketplace_id' => $pedido->id,
                'numero' => $pedido->numeroVentaMarketplace(),
                'cliente_id' => $cliente->id,
                'user_id' => $vendedorId,
                'owner_id' => $ownerId,
                'fecha' => $fecha->toDateString(),
                'subtotal' => $pedido->subtotal,
                'iva' => $pedido->impuesto,
                'total' => $pedido->total,
                'metodo_pago' => match (strtolower($pedido->metodo_pago ?? '')) {
                    'efectivo' => 'efectivo',
                    'tarjeta', 'debito', 'credito', 'webpay', 'paypal', 'mercadopago' => 'tarjeta',
                    'transferencia' => 'transferencia',
                    default => 'otro',
                },
                'estado' => 'pagada',
                'delivery_recipient_name' => $pedido->nombre_cliente,
                'delivery_phone' => $pedido->telefono_cliente,
                'delivery_address' => $pedido->direccion_cliente,
                'notas' => "Originado desde Pedido Marketplace #{$pedido->numero_pedido}. ".($pedido->notas ?? ''),
            ]);

            $almacenes = Almacen::withoutGlobalScope(OwnerScope::class)
                ->where('owner_id', $ownerId)->where('activo', true)->select('id');
            $salidas = [];
            $items = $pedido->items()->withoutGlobalScope(OwnerScope::class)->orderBy('producto_id')->orderBy('id')->get();
            foreach ($items as $item) {
                $producto = Producto::withoutGlobalScope(OwnerScope::class)->whereKey($item->producto_id)->where('owner_id', $ownerId)->first();
                $cantidad = (float) $item->cantidad;
                if (! $producto) {
                    throw new StockInsufficientException("Producto #{$item->producto_id}", $cantidad, 0, $item->producto_id);
                }

                if (! $producto->is_service) {
                    $tieneInventario = Inventario::withoutGlobalScope(OwnerScope::class)
                        ->where('producto_id', $producto->id)
                        ->exists();
                    $inventarios = Inventario::withoutGlobalScope(OwnerScope::class)
                        ->where('producto_id', $producto->id)
                        ->whereIn('almacen_id', clone $almacenes)
                        ->where('cantidad', '>', 0)
                        ->orderBy('almacen_id')
                        ->lockForUpdate()
                        ->get();

                    $disponible = round((float) $inventarios->sum('cantidad'), 3);
                    if ($tieneInventario && $disponible < $cantidad) {
                        throw new StockInsufficientException($producto->nombre, $cantidad, $disponible, $producto->id);
                    }

                    $pendiente = $cantidad;
                    foreach ($inventarios as $inventario) {
                        $descuento = min($pendiente, $inventario->cantidad);
                        $inventario->decrement('cantidad', $descuento);
                        InventoryMovement::create([
                            'venta_id' => $venta->id,
                            'owner_id' => $ownerId,
                            'user_id' => $vendedorId,
                            'product_id' => $producto->id,
                            'source_warehouse_id' => $inventario->almacen_id,
                            'type' => 'EGRESO',
                            'quantity' => $descuento,
                            'description' => "Venta marketplace #{$pedido->numero_pedido} - Venta #{$venta->id}",
                        ]);
                        $salidas[$inventario->almacen_id] = ($salidas[$inventario->almacen_id] ?? 0) + $descuento;
                        $pendiente = round($pendiente - $descuento, 3);
                        if ($pendiente <= 0) {
                            break;
                        }
                    }
                }

                $detalle = new DetalleVenta([
                    'venta_id' => $venta->id,
                    'producto_id' => $producto->id,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $item->precio_unitario,
                    'subtotal' => $item->subtotal,
                ]);
                $detalle->setRelation('producto', $producto)->forceFill(['owner_id' => $ownerId])->save();
            }

            if ($salidas !== []) {
                $venta->update(['almacen_id' => array_key_first($salidas)]);
                $venta->almacenes()->attach(array_map(fn (float $cantidad): array => ['cantidad_descontada' => $cantidad], $salidas));
            }

            Tesoreria::create([
                'tipo' => 'ingreso',
                'monto' => $pedido->total,
                'cuenta' => 'Caja/Banco',
                'descripcion' => "Venta Marketplace - Pedido #{$pedido->numero_pedido}",
                'fecha' => $fecha,
                'referencia' => $venta->numero,
                'user_id' => $vendedorId,
                'owner_id' => $ownerId,
            ]);

            $asiento = Asiento::create([
                'fecha' => $fecha,
                'numero' => 'AS-'.$venta->numero,
                'descripcion' => "Registro de venta marketplace #{$pedido->numero_pedido}",
                'tipo' => 'venta',
                'total_debe' => $pedido->total,
                'total_haber' => $pedido->total,
                'estado' => true,
                'owner_id' => $ownerId,
            ]);
            $asiento->detalles()->createMany([
                ['cuenta' => 'Caja/Banco', 'cuenta_codigo' => '1.1.01', 'debe' => $pedido->total, 'haber' => 0, 'owner_id' => $ownerId],
                ['cuenta' => 'Ventas Marketplace', 'cuenta_codigo' => '4.1.01', 'debe' => 0, 'haber' => $pedido->total - $pedido->impuesto, 'owner_id' => $ownerId],
            ]);
            if ($pedido->impuesto > 0) {
                $asiento->detalles()->create([
                    'cuenta' => 'IVA Débito Fiscal', 'cuenta_codigo' => '2.1.03', 'debe' => 0, 'haber' => $pedido->impuesto, 'owner_id' => $ownerId,
                ]);
            }

            $pedido->update(['erp_synced_at' => $fecha]);

            return $venta;
        }, attempts: 3);
    }
}
