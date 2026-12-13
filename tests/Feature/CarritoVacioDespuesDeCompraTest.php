<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Pedido;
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
        'codigo' => 'PROD-CARRITO-VACIO',
        'nombre' => 'Producto Carrito Vacío',
        'precio_venta' => 2000,
        'unidad_medida' => 'unidad',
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

test('el carrito de la tienda se vacía de la sesión tras crear un pedido', function () {
    // Simular que el cliente tiene productos en el carrito de la tienda.
    $carritoKey = 'carrito_tienda_'.$this->publicProfile->id;
    session([$carritoKey => [$this->producto->id => 2]]);

    expect(session($carritoKey))->toBe([$this->producto->id => 2]);

    $response = $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 1,
                ],
            ],
            'nombre_cliente' => 'Cliente Carrito',
            'telefono_cliente' => '+56 9 12345678',
            'direccion_cliente' => 'Dirección Test 123',
        ]);

    $response->assertSessionDoesntHaveErrors();
    $response->assertStatus(302);

    // El pedido se creó correctamente.
    $this->assertDatabaseHas('pedidos', [
        'cliente_id' => $this->customer->id,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    // El carrito de la sesión debe haber quedado vacío tras la compra.
    expect(session()->get($carritoKey, []))->toBe([]);
});

test('el carrito se vacía incluso cuando el pago es efectivo y el pedido queda confirmado', function () {
    $carritoKey = 'carrito_tienda_'.$this->publicProfile->id;
    session([$carritoKey => [$this->producto->id => 3]]);

    $this->actingAs($this->customer)
        ->post(route('tienda.checkout', ['slug' => $this->publicProfile->slug]), [
            'public_profile_id' => $this->publicProfile->id,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 1,
                ],
            ],
            'nombre_cliente' => 'Cliente Efectivo',
            'telefono_cliente' => '+56912345678',
            'direccion_cliente' => 'Calle Test 123',
            'metodo_pago' => 'efectivo',
        ])
        ->assertRedirect();

    $pedido = Pedido::withoutGlobalScopes()->where('cliente_id', $this->customer->id)->sole();
    expect($pedido->estado)->toBe('confirmado');

    // El carrito no debe contener los productos ya comprados.
    expect(session()->get($carritoKey, []))->toBe([]);
});
