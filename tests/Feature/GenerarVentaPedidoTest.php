<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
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
