<?php

use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function ventaRapidaHeaders(User $owner): array
{
    return [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$owner->api_token,
        'X-Owner-ID' => (string) $owner->id,
    ];
}

beforeEach(function () {
    $this->owner = User::factory()->create([
        'business_name' => 'Gas Sur',
        'api_token' => Str::random(60),
        'telegram_id' => '8604968158',
    ]);

    $this->almacen = Almacen::factory()->create([
        'owner_id' => $this->owner->id,
        'user_id' => $this->owner->id,
    ]);
});

test('la ruta usa los middlewares de escritura del bot', function () {
    $route = collect(Route::getRoutes())->first(
        fn ($route) => $route->uri() === 'api/v1/bot/ventas-rapidas'
    );

    expect($route)->not->toBeNull()
        ->and($route->middleware())->toContain('agent-api')
        ->toContain('ability:agent:write')
        ->toContain('throttle:agent-write');
});

test('registra una venta rápida con cliente y productos en lenguaje natural', function () {
    $cliente = Cliente::factory()->create([
        'owner_id' => $this->owner->id,
        'nombre' => 'El Perro',
    ]);

    $gas = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas Licuado 15 Kg',
        'codigo' => 'GAS15',
        'precio_venta' => 10000,
        'envase_retornable' => false,
    ]);

    $bidon = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Bidón Agua 20L',
        'codigo' => 'BID20',
        'precio_venta' => 3000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $gas->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
        'cantidad_minima' => 0,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $bidon->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 8,
        'cantidad_minima' => 0,
    ]);

    $response = $this->postJson('/api/v1/bot/ventas-rapidas', [
        // Telegram manda el id como número; el endpoint debe aceptarlo igual.
        'sender_id' => 8604968158,
        'cliente_texto' => 'el perro',
        'items' => [
            ['producto' => 'gas 15kg', 'cantidad' => 6],
            ['producto' => 'bidones', 'cantidad' => 5],
        ],
    ], ventaRapidaHeaders($this->owner));

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('cliente', 'El Perro')
        ->assertJsonPath('subtotal', 75000)
        ->assertJsonPath('iva', 14250)
        ->assertJsonPath('total', '$ 89.250')
        ->assertJsonPath('total_numerico', 89250)
        ->assertJsonCount(2, 'items_descontados');

    $venta = Venta::withoutGlobalScopes()->firstOrFail();

    expect($venta->owner_id)->toBe($this->owner->id)
        ->and($venta->user_id)->toBe($this->owner->id)
        ->and($venta->cliente_id)->toBe($cliente->id)
        ->and($venta->numero)->toStartWith('FV-')
        ->and((float) $venta->total)->toBe(89250.0);

    expect(DetalleVenta::withoutGlobalScopes()->where('venta_id', $venta->id)->count())->toBe(2);

    expect((float) Inventario::where('producto_id', $gas->id)->value('cantidad'))->toBe(4.0)
        ->and((float) Inventario::where('producto_id', $bidon->id)->value('cantidad'))->toBe(3.0);

    $this->getJson('/api/v1/bot/ventas', ventaRapidaHeaders($this->owner))
        ->assertOk()
        ->assertJsonPath('data.items.0.numero', $venta->numero);
});

test('rechaza la venta si el telegram_id no está vinculado', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'precio_venta' => 1000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
    ]);

    $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '999999999',
        'items' => [
            ['producto' => $producto->nombre, 'cantidad' => 1],
        ],
    ], ventaRapidaHeaders($this->owner))
        ->assertStatus(403)
        ->assertJsonPath('status', 'error');

    expect(Venta::withoutGlobalScopes()->count())->toBe(0);
});

test('rechaza un usuario de telegram de otro tenant', function () {
    $otroOwner = User::factory()->create([
        'api_token' => Str::random(60),
    ]);

    User::factory()->create([
        'telegram_id' => '111222333',
        'owner_id' => $otroOwner->id,
    ]);

    $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '111222333',
        'items' => [
            ['producto' => 'gas 15kg', 'cantidad' => 1],
        ],
    ], ventaRapidaHeaders($this->owner))
        ->assertStatus(403)
        ->assertJsonPath('status', 'error');
});

test('devuelve clarification cuando el cliente es ambiguo', function () {
    Cliente::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'El Perro']);
    Cliente::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'El Perro Negro']);

    $producto = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'precio_venta' => 1000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
    ]);

    $response = $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'cliente_texto' => 'Perro',
        'items' => [
            ['producto' => $producto->nombre, 'cantidad' => 1],
        ],
    ], ventaRapidaHeaders($this->owner));

    $response->assertOk()
        ->assertJsonPath('status', 'clarification')
        ->assertJsonPath('tipo', 'cliente')
        ->assertJsonCount(2, 'candidatos');

    expect(Venta::withoutGlobalScopes()->count())->toBe(0);
});

test('devuelve clarification indicando el ítem cuando el producto no existe', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas Licuado 15 Kg',
        'precio_venta' => 10000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
    ]);

    $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'items' => [
            ['producto' => 'gas 99kg', 'cantidad' => 1],
        ],
    ], ventaRapidaHeaders($this->owner))
        ->assertOk()
        ->assertJsonPath('status', 'clarification')
        ->assertJsonPath('tipo', 'producto')
        ->assertJsonPath('item_index', 0)
        ->assertJsonPath('candidatos', []);

    expect(Venta::withoutGlobalScopes()->count())->toBe(0);
});

test('devuelve clarification cuando el producto es ambiguo', function () {
    Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas 15 Kg',
        'precio_venta' => 10000,
        'envase_retornable' => false,
    ]);

    Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas 15 Kg Premium',
        'precio_venta' => 12000,
        'envase_retornable' => false,
    ]);

    $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'items' => [
            ['producto' => 'gas 15', 'cantidad' => 1],
        ],
    ], ventaRapidaHeaders($this->owner))
        ->assertOk()
        ->assertJsonPath('status', 'clarification')
        ->assertJsonPath('tipo', 'producto')
        ->assertJsonCount(2, 'candidatos');
});

test('rechaza la venta sin stock suficiente y no descuenta inventario', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas Licuado 15 Kg',
        'precio_venta' => 10000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 2,
    ]);

    $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'items' => [
            ['producto' => 'gas 15kg', 'cantidad' => 6],
        ],
    ], ventaRapidaHeaders($this->owner))
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('tipo', 'stock');

    expect(Venta::withoutGlobalScopes()->count())->toBe(0)
        ->and((float) Inventario::where('producto_id', $producto->id)->value('cantidad'))->toBe(2.0);
});

test('usa cliente genérico cuando no viene cliente_texto', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Gas Licuado 15 Kg',
        'precio_venta' => 10000,
        'envase_retornable' => false,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $producto->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 5,
    ]);

    $response = $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'items' => [
            ['producto' => 'gas 15kg', 'cantidad' => 2],
        ],
    ], ventaRapidaHeaders($this->owner));

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('cliente', 'Cliente genérico')
        ->assertJsonPath('cliente_id', null);

    expect(Venta::withoutGlobalScopes()->firstOrFail()->cliente_id)->toBeNull();
});

test('maneja envases retornables y suma su precio al total', function () {
    $envase = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Cilindro Gas 15 Kg',
        'codigo' => 'CIL15',
        'precio_venta' => 5000,
        'envase_retornable' => false,
    ]);

    $recarga = Producto::factory()->create([
        'owner_id' => $this->owner->id,
        'categoria_id' => null,
        'nombre' => 'Recarga Gas 15 Kg',
        'codigo' => 'REC15',
        'precio_venta' => 10000,
        'envase_retornable' => true,
        'envase_producto_id' => $envase->id,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $recarga->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
    ]);

    Inventario::create([
        'owner_id' => $this->owner->id,
        'producto_id' => $envase->id,
        'almacen_id' => $this->almacen->id,
        'cantidad' => 10,
    ]);

    $response = $this->postJson('/api/v1/bot/ventas-rapidas', [
        'telegram_id' => '8604968158',
        'items' => [
            ['producto' => 'recarga gas 15kg', 'cantidad' => 2],
        ],
    ], ventaRapidaHeaders($this->owner));

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('subtotal', 30000)
        ->assertJsonPath('total_numerico', 35700)
        ->assertJsonCount(1, 'envases');

    $venta = Venta::withoutGlobalScopes()->firstOrFail();

    expect((float) Inventario::where('producto_id', $recarga->id)->value('cantidad'))->toBe(8.0)
        ->and((float) Inventario::where('producto_id', $envase->id)->value('cantidad'))->toBe(8.0)
        ->and(DetalleVenta::withoutGlobalScopes()->where('venta_id', $venta->id)->count())->toBe(2);
});
