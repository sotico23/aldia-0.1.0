<?php

namespace Tests\Feature;

use App\Exceptions\StockInsufficientException;
use App\Livewire\Ventas\Index;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\InventoryMovement;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use App\Models\Venta;
use App\Traits\ErpSyncTrait;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->storeOwner = User::factory()->create();
    $this->publicProfile = PublicProfile::factory()->create([
        'user_id' => $this->storeOwner->id,
        'owner_id' => $this->storeOwner->getOwnerId(),
    ]);
    $this->almacen = Almacen::factory()->create([
        'user_id' => $this->storeOwner->id,
        'owner_id' => $this->storeOwner->getOwnerId(),
    ]);
    $this->categoria = Categoria::factory()->create([
        'user_id' => $this->storeOwner->id,
    ]);
    $this->producto = Producto::factory()->create([
        'owner_id' => $this->storeOwner->getOwnerId(),
        'precio_venta' => 20000,
        'categoria_id' => $this->categoria->id,
    ]);

    // Crear stock inicial en inventario
    Inventario::create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 50,
        'cantidad_minima' => 5,
        'owner_id' => $this->storeOwner->getOwnerId(),
    ]);
});

test('syncPedidoToErp decrementa stock del producto en inventarios', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 10,
        'subtotal' => 200000,
    ]);

    // Usar el trait en un objeto anónimo para testing
    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    // Stock debe haber decrementado: 50 - 10 = 40
    $inventario = Inventario::where('producto_id', $this->producto->id)->first();
    expect((float) $inventario->cantidad)->toBe(40.0);

    // Movimiento de inventario debe existir
    $this->assertDatabaseHas('inventory_movements', [
        'product_id' => $this->producto->id,
        'type' => 'EGRESO',
        'quantity' => 10,
    ]);

    // Pedido marcado como sincronizado
    $pedido->refresh();
    expect($pedido->erp_synced_at)->not->toBeNull();
});

test('manual and automatic conversion reuse one numbered sale and record the actual warehouses and time', function () {
    $this->travelTo(now()->setTime(14, 27, 3));
    $ownerId = $this->storeOwner->getOwnerId();
    $this->storeOwner->givePermissionTo(
        Permission::findOrCreate('comercial.oportunidades.viewAny'),
        Permission::findOrCreate('ventas.ventas.create'),
        Permission::findOrCreate('ventas.ventas.viewAny'),
    );
    $secondWarehouse = Almacen::factory()->create(['owner_id' => $ownerId, 'nombre' => 'Despacho norte']);
    Inventario::where('producto_id', $this->producto->id)->update(['cantidad' => 1]);
    Inventario::create(['owner_id' => $ownerId, 'producto_id' => $this->producto->id, 'almacen_id' => $secondWarehouse->id, 'cantidad' => 5]);

    $pedido = Pedido::factory()->create([
        'owner_id' => $ownerId, 'user_id' => $this->storeOwner->id, 'public_profile_id' => $this->publicProfile->id,
        'numero_pedido' => 'PED-MARKETPLACE-001', 'estado' => 'entregado',
    ]);
    PedidoItem::create([
        'pedido_id' => $pedido->id, 'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre, 'cantidad' => 2.5,
        'precio_unitario' => 1000, 'subtotal' => 2500,
    ]);

    $this->actingAs($this->storeOwner);
    $route = route('pedidos-recibidos.generar-venta', $pedido);
    $this->post($route)->assertRedirect(route('ventas.index'))->assertSessionHasNoErrors();
    $this->post($route)->assertRedirect(route('ventas.index'))->assertSessionHasNoErrors();

    $syncer = new class
    {
        use ErpSyncTrait;
    };
    $venta = Venta::sole();
    expect($syncer->syncPedidoToErp($pedido)->is($venta))->toBeTrue()
        ->and($venta->numero)->toBe('VMT-MARKETPLACE-001')
        ->and($venta->pedido_marketplace_id)->toEqual($pedido->id)
        ->and($venta->almacenes->pluck('nombre')->all())->toContain($this->almacen->nombre, 'Despacho norte');
    $this->assertDatabaseCount('tesorerias', 1);
    $this->assertDatabaseCount('inventory_movements', 2);
    $this->assertDatabaseHas('inventarios', ['almacen_id' => $secondWarehouse->id, 'cantidad' => 3.5]);
    Livewire::test(Index::class)->call('ver', $venta->id)
        ->assertSee('VMT-MARKETPLACE-001')->assertSee('Despacho norte')->assertSee('14:27');
});

test('an existing marketplace sale with a missing number is reused without creating inventory movements', function () {
    $ownerId = $this->storeOwner->getOwnerId();
    $pedido = Pedido::factory()->create([
        'owner_id' => $ownerId, 'user_id' => $this->storeOwner->id, 'public_profile_id' => $this->publicProfile->id,
        'numero_pedido' => 'PED-MARKETPLACE-OLD',
    ]);
    $venta = Venta::factory()->create([
        'owner_id' => $ownerId, 'numero' => null,
        'notas' => 'Generado automáticamente desde Pedido #'.$pedido->numero_pedido,
    ]);
    $syncer = new class
    {
        use ErpSyncTrait;
    };

    expect($syncer->syncPedidoToErp($pedido)->is($venta))->toBeTrue()
        ->and($venta->fresh()->numero)->toBe('VMT-MARKETPLACE-OLD');
    $this->assertDatabaseCount('ventas', 1);
    $this->assertDatabaseEmpty('inventory_movements');
});

test('syncPedidoToErp guarda destinatario y dirección del pedido en la venta', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
        'numero_pedido' => 'PED-DELIV-001',
        'nombre_cliente' => 'Ana Destinataria',
        'telefono_cliente' => '+56987654321',
        'direccion_cliente' => 'Av. Siempre Viva 742',
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 1,
        'subtotal' => $this->producto->precio_venta,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    $venta = Venta::withoutGlobalScopes()->where('numero', 'VMT-DELIV-001')->firstOrFail();

    expect($venta->delivery_recipient_name)->toBe('Ana Destinataria')
        ->and($venta->delivery_phone)->toBe('+56987654321')
        ->and($venta->delivery_address)->toBe('Av. Siempre Viva 742');
});

test('syncPedidoToErp crea movimiento de inventario por cada item', function () {
    $producto2 = Producto::factory()->create([
        'owner_id' => $this->storeOwner->getOwnerId(),
        'precio_venta' => 35000,
        'categoria_id' => $this->categoria->id,
    ]);

    Inventario::create([
        'producto_id' => $producto2->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 25,
        'cantidad_minima' => 5,
    ]);

    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 5,
        'subtotal' => 100000,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $producto2->id,
        'nombre_producto' => $producto2->nombre,
        'precio_unitario' => $producto2->precio_venta,
        'cantidad' => 8,
        'subtotal' => 280000,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    // Stock decrementado para ambos productos
    expect((float) Inventario::where('producto_id', $this->producto->id)->first()->cantidad)->toBe(45.0);
    expect((float) Inventario::where('producto_id', $producto2->id)->first()->cantidad)->toBe(17.0);

    // Dos movimientos EGRESO creados
    $movimientos = InventoryMovement::where('type', 'EGRESO')
        ->where('product_id', '!=', null)
        ->get();
    expect($movimientos->count())->toBe(2);
});

test('syncPedidoToErp lanza StockInsufficientException cuando stock es insuficiente', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 100, // Stock solo tiene 50
        'subtotal' => 2000000,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    // Debería lanzar excepción (Pest captura excepciones automáticamente)
    // Verificar que no se creó ningún registro
    $this->assertDatabaseEmpty('ventas');
    $this->assertDatabaseEmpty('inventory_movements');
    $pedido->refresh();
    expect($pedido->erp_synced_at)->toBeNull();
})->throws(StockInsufficientException::class, 'Stock insuficiente');

test('syncPedidoToErp no modifica erp_synced_at cuando falla por stock', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
        'erp_synced_at' => null,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 999,
        'subtotal' => 19980000,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    try {
        $syncer->syncPedidoToErp($pedido);
    } catch (StockInsufficientException $e) {
        // Esperado
    }

    $pedido->refresh();
    expect($pedido->erp_synced_at)->toBeNull();
    $this->assertDatabaseEmpty('ventas');
    $this->assertDatabaseEmpty('inventory_movements');
});

test('syncPedidoToErp es atomico: rollback completo si falla un item', function () {
    $producto2 = Producto::factory()->create([
        'owner_id' => $this->storeOwner->getOwnerId(),
        'precio_venta' => 50000,
        'categoria_id' => $this->categoria->id,
    ]);

    // producto2 no tiene stock
    Inventario::create([
        'producto_id' => $producto2->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 0,
        'cantidad_minima' => 1,
    ]);

    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 5,
        'subtotal' => 100000,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $producto2->id,
        'nombre_producto' => $producto2->nombre,
        'precio_unitario' => $producto2->precio_venta,
        'cantidad' => 10,
        'subtotal' => 500000,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    try {
        $syncer->syncPedidoToErp($pedido);
    } catch (StockInsufficientException $e) {
        // Esperado
    }

    // Rollback completo: nada se creó
    $this->assertDatabaseEmpty('ventas');
    $this->assertDatabaseEmpty('detalle_ventas');
    $this->assertDatabaseEmpty('inventory_movements');
    $this->assertDatabaseEmpty('tesoreria');
    $this->assertDatabaseEmpty('asientos');

    // Stock no fue tocado
    expect((float) Inventario::where('producto_id', $this->producto->id)->first()->cantidad)->toBe(50.0);

    $pedido->refresh();
    expect($pedido->erp_synced_at)->toBeNull();
});

test('syncPedidoToErp no se ejecuta si ya esta sincronizado', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
        'erp_synced_at' => now(),
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    // No debe crear nada adicional
    $this->assertDatabaseEmpty('ventas');
    $this->assertDatabaseEmpty('inventory_movements');
});

test('syncPedidoToErp no se ejecuta si no tiene publicProfile', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => null,
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 5,
        'subtotal' => 100000,
    ]);

    $syncer = new class
    {
        use ErpSyncTrait;
    };

    $syncer->syncPedidoToErp($pedido);

    $this->assertDatabaseEmpty('ventas');
    $this->assertDatabaseEmpty('inventory_movements');
});
