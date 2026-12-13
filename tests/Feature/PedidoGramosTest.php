<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;

beforeEach(function () {
    $this->customer = User::factory()->create();
    $this->storeOwner = User::factory()->create();
    $this->categoria = Categoria::factory()->create();
    $this->publicProfile = PublicProfile::factory()->create([
        'user_id' => $this->storeOwner->id,
        'owner_id' => $this->storeOwner->id,
    ]);
    $this->producto = Producto::factory()->create([
        'codigo' => 'PROD-MKT-GRAMOS',
        'nombre' => 'Producto Marketplace Grameable',
        'precio_venta' => 2000,
        'unidad_medida' => 'kg',
        'categoria_id' => $this->categoria->id,
        'owner_id' => $this->storeOwner->id,
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);
    $this->almacen = Almacen::factory()->create([
        'owner_id' => $this->storeOwner->id,
        'activo' => true,
    ]);
    Inventario::factory()->create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 1000,
        'owner_id' => $this->storeOwner->id,
    ]);
});

test('crear accepts decimal quantity in kg', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 0.500,
                ],
            ],
            'nombre_cliente' => 'Cliente Test',
            'telefono_cliente' => '+56 9 12345678',
            'direccion_cliente' => 'Dirección Test 123',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $this->assertDatabaseHas('pedido_items', [
        'producto_id' => $this->producto->id,
        'cantidad' => 0.500,
    ]);
});

test('cash checkout records the complete marketplace journal number', function () {
    $this->actingAs($this->customer)
        ->post(route('tienda.checkout', $this->publicProfile->slug), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [['producto_id' => $this->producto->id, 'cantidad' => 1]],
            'nombre_cliente' => 'Cliente Efectivo',
            'telefono_cliente' => '+56912345678',
            'direccion_cliente' => 'Calle Test 123',
            'metodo_pago' => 'efectivo',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $pedido = Pedido::withoutGlobalScopes()->where('cliente_id', $this->customer->id)->sole();
    $numeroVenta = $pedido->numeroVentaMarketplace();

    expect(strlen('AS-'.$numeroVenta))->toBeGreaterThan(20);

    $this->assertDatabaseHas('ventas', [
        'pedido_marketplace_id' => $pedido->id,
        'numero' => $numeroVenta,
        'metodo_pago' => 'efectivo',
    ]);
    $this->assertDatabaseHas('asientos', [
        'numero' => 'AS-'.$numeroVenta,
        'owner_id' => $this->storeOwner->id,
        'total_debe' => $pedido->total,
        'total_haber' => $pedido->total,
    ]);
});

test('crear accepts integer quantity', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 3,
                ],
            ],
            'nombre_cliente' => 'Cliente Test',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $this->assertDatabaseHas('pedido_items', [
        'producto_id' => $this->producto->id,
        'cantidad' => 3,
    ]);
});

test('crear acepta productos legados sin perfil público del mismo propietario', function () {
    $productoLegado = Producto::factory()->create([
        'user_id' => $this->storeOwner->id,
        'owner_id' => $this->storeOwner->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => null,
        'nombre' => 'Producto legado',
    ]);

    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $productoLegado->id,
                    'cantidad' => 1,
                ],
            ],
            'nombre_cliente' => 'Cliente Test',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $this->assertDatabaseHas('pedido_items', [
        'producto_id' => $productoLegado->id,
        'cantidad' => 1,
    ]);
});

test('crear rejects quantity below 0.001', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 0.0001,
                ],
            ],
            'nombre_cliente' => 'Cliente Test',
        ]);

    $response->assertStatus(302);
    $response->assertSessionHasErrors(['items.0.cantidad']);
});

test('crear rejects negative quantity', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => -1,
                ],
            ],
            'nombre_cliente' => 'Cliente Test',
        ]);

    $response->assertStatus(302);
    $response->assertSessionHasErrors(['items.0.cantidad']);
});

test('crear stores decimal with 3 decimal precision in pedido_items', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 1.250,
                ],
            ],
            'nombre_cliente' => 'Cliente Precisión',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $item = PedidoItem::where('producto_id', $this->producto->id)->first();
    expect($item)->not->toBeNull();
    expect((float) $item->cantidad)->toBe(1.250);
});

test('crear calculates subtotal proportionally for decimal quantity', function () {
    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 0.500,
                ],
            ],
            'nombre_cliente' => 'Cliente Subtotal',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $item = PedidoItem::where('producto_id', $this->producto->id)->first();
    expect($item)->not->toBeNull();
    // precio_venta = 2000, cantidad = 0.500 => 2000 * 0.500 = 1000
    expect((float) $item->subtotal)->toBe(1000.0);
});

test('crear accepts multiple items with decimal quantities', function () {
    $producto2 = Producto::factory()->create([
        'codigo' => 'PROD-MKT-DOS',
        'nombre' => 'Segundo Producto',
        'precio_venta' => 1000,
        'unidad_medida' => 'lt',
        'categoria_id' => $this->categoria->id,
        'owner_id' => $this->storeOwner->id,
        'user_id' => $this->storeOwner->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);
    Inventario::factory()->create([
        'producto_id' => $producto2->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 1000,
        'owner_id' => $this->storeOwner->id,
    ]);

    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 0.500,
                ],
                [
                    'producto_id' => $producto2->id,
                    'cantidad' => 0.750,
                ],
            ],
            'nombre_cliente' => 'Cliente Multi Item',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    $this->assertDatabaseHas('pedido_items', [
        'producto_id' => $this->producto->id,
        'cantidad' => 0.500,
    ]);
    $this->assertDatabaseHas('pedido_items', [
        'producto_id' => $producto2->id,
        'cantidad' => 0.750,
    ]);
});


test('checkout clears purchased cart only after accepting the order', function () {
    $key = \App\Support\MarketplaceCart::key($this->publicProfile->id);
    $otherKey = \App\Support\MarketplaceCart::key('otra-tienda');
    $cart = [$this->producto->id => 0.500];
    $this->actingAs($this->customer)->withSession([
        $key => $cart,
        $otherKey => [123 => 2],
    ]);

    $data = [
        'public_profile_id' => $this->publicProfile->id,
        'items' => [['producto_id' => $this->producto->id, 'cantidad' => 0.500]],
        'nombre_cliente' => 'Cliente Test',
        'metodo_pago' => 'efectivo',
    ];
    $url = route('tienda.checkout', $this->publicProfile->slug);

    $this->post($url, [...$data, 'nombre_cliente' => ''])
        ->assertSessionHasErrors('nombre_cliente')
        ->assertSessionHas($key, $cart);

    $this->post($url, $data)
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionMissing($key)
        ->assertSessionHas($otherKey, [123 => 2]);
});
