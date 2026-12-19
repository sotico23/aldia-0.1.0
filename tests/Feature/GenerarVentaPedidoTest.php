<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\DeliveryRate;
use App\Models\Entrega;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\Repartidor;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->owner->givePermissionTo(Permission::firstOrCreate([
        'name' => 'ventas.ventas.create',
        'guard_name' => 'web',
    ]));

    $this->profile = PublicProfile::factory()->create([
        'user_id' => $this->owner->id,
        'owner_id' => $this->owner->getOwnerId(),
        'slug' => 'tienda-test-'.$this->owner->id,
        'is_active' => true,
    ]);

    $this->almacen = Almacen::factory()->create([
        'user_id' => $this->owner->id,
        'owner_id' => $this->owner->getOwnerId(),
    ]);

    $this->categoria = Categoria::factory()->create([
        'owner_id' => $this->owner->getOwnerId(),
    ]);

    $this->producto = Producto::factory()->create([
        'owner_id' => $this->owner->getOwnerId(),
        'precio_venta' => 20000,
        'categoria_id' => $this->categoria->id,
        'activo' => true,
    ]);

    Inventario::create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 50,
        'cantidad_minima' => 5,
        'owner_id' => $this->owner->getOwnerId(),
    ]);
});

test('el vendedor publica el pedido original en el pool desde su detalle', function () {
    $this->owner->givePermissionTo(Permission::findOrCreate('flota.entregas.create'));
    $pedido = Pedido::factory()->create([
        'owner_id' => $this->owner->getOwnerId(), 'user_id' => $this->owner->id, 'estado' => 'confirmado',
    ]);
    $pedido->update(['costo_envio' => 0, 'direccion_cliente' => 'Avenida Central 123, Quilicura']);
    $this->producto->update(['precio_envio' => 3100, 'envio_gratis' => false]);
    PedidoItem::create([
        'pedido_id' => $pedido->id, 'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre, 'precio_unitario' => 20000,
        'cantidad' => 2, 'subtotal' => 40000, 'owner_id' => $pedido->owner_id,
    ]);
    $this->actingAs($this->owner)->get(route('pedidos-recibidos.show', $pedido))
        ->assertInertia(fn (Assert $page) => $page->component('Backend/PedidosRecibidos/Show')
            ->where('puedeGenerarVenta', true)->where('reparto.permitido', true)->where('reparto.registrado', false)
            ->where('reparto.despacho.monto', 3100));

    $this->put(route('pedidos-recibidos.estado', $pedido), ['estado' => 'preparando'])->assertSessionHasNoErrors();
    $payload = ['estado_asignacion' => 'libre', 'ganancia_repartidor' => 1500, 'direccion' => 'Avenida Central 123',
        'fecha_entrega' => now()->toDateString(), 'estado' => 'pendiente'];
    $route = route('pedidos-recibidos.reparto', $pedido);
    $this->post($route, [...$payload, 'ganancia_repartidor' => null])->assertSessionHasErrors('ganancia_repartidor');
    $this->post($route, $payload)->assertRedirect(route('pedidos-recibidos.show', $pedido));
    $this->post($route, $payload)->assertSessionHasErrors('reparto');
    expect(Entrega::where('pedido_id', $pedido->id)->sole()->estado_asignacion)->toBe('libre')
        ->and($pedido->fresh()->estado)->toBe('preparando')
        ->and((float) $pedido->fresh()->ganancia_repartidor)->toBe(1500.0)
        ->and($pedido->fresh()->pool_bloqueado)->toBeFalse();
});

test('el reparto directo solo admite repartidores disponibles del mismo negocio', function () {
    $this->owner->givePermissionTo(Permission::findOrCreate('flota.entregas.create'));
    $pedido = Pedido::factory()->create([
        'owner_id' => $this->owner->getOwnerId(), 'user_id' => $this->owner->id, 'estado' => 'confirmado',
    ]);
    $pedido->update(['direccion_cliente' => 'Calle 1, penaflor', 'costo_envio' => 1200, 'pool_bloqueado' => true]);
    DeliveryRate::create(['owner_id' => $pedido->owner_id, 'calculation_type' => 'comuna', 'commune' => 'Peñaflor', 'cost' => 4000, 'is_active' => true]);
    $propio = Repartidor::factory()->create([
        'owner_id' => $this->owner->getOwnerId(), 'driver_type' => Repartidor::TYPE_EMPLOYEE, 'approval_status' => Repartidor::APPROVAL_APPROVED, 'estado' => 'disponible',
    ]);
    $ajeno = Repartidor::factory()->create(['owner_id' => User::factory()->create()->getOwnerId()]);
    $payload = ['estado_asignacion' => 'asignado', 'repartidor_id' => $ajeno->id, 'direccion' => 'Avenida Central 123',
        'fecha_entrega' => now()->toDateString(), 'estado' => 'pendiente'];
    $route = route('pedidos-recibidos.reparto', $pedido);
    $this->actingAs($this->owner)->post($route, $payload)->assertSessionHasErrors('repartidor_id');
    $this->post($route, [...$payload, 'repartidor_id' => $propio->id])->assertRedirect();
    expect($pedido->fresh()->repartidor_id)->toBe($propio->user_id)
        ->and((int) $pedido->fresh()->ganancia_repartidor)->toBe(4000)
        ->and($pedido->fresh()->pool_entrada_at)->toBeNull();
});

test('puede convertir un pedido de marketplace confirmado en venta', function () {
    $pedido = Pedido::factory()->create([
        'user_id' => $this->owner->id,
        'public_profile_id' => $this->profile->id,
        'estado' => 'confirmado',
    ]);

    PedidoItem::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $this->producto->id,
        'nombre_producto' => $this->producto->nombre,
        'precio_unitario' => $this->producto->precio_venta,
        'cantidad' => 2,
        'subtotal' => 40000,
        'owner_id' => $this->owner->getOwnerId(),
    ]);

    $response = $this->actingAs($this->owner)
        ->post(route('pedidos-recibidos.generar-venta', $pedido));

    $response->assertRedirect(route('ventas.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('ventas', [
        'pedido_marketplace_id' => $pedido->id,
        'estado' => 'pagada',
    ]);
});
