<?php

use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\PaymentConfig;
use App\Models\PaymentSession;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use App\Services\WebpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->vendor = User::factory()->create();
    $this->buyer = User::factory()->create();

    $this->profile = PublicProfile::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'is_active' => true,
        'slug' => 'tienda-webpay',
    ]);

    $categoria = Categoria::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'activo' => true,
    ]);

    $producto = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $categoria->id,
        'precio_venta' => 10000,
        'activo' => true,
    ]);

    Inventario::factory()->create([
        'owner_id' => $this->vendor->id,
        'producto_id' => $producto->id,
        'cantidad' => 100,
    ]);

    $this->producto = $producto;

    PaymentConfig::create([
        'owner_id' => $this->vendor->id,
        'commerce_code' => '597055555532',
        'api_key' => 'test-api-key',
        'environment' => 'integration',
        'is_active' => true,
    ]);

    $this->mock(WebpayService::class, function ($mock) {
        $mock->shouldReceive('createTransaction')->andReturn(new class
        {
            public function getToken(): string
            {
                return 'mock-token';
            }

            public function getUrl(): string
            {
                return 'https://mock.url';
            }
        });
    });
});

test('el checkout webpay redirige a la ruta del pedido en vez de a la de factura', function () {
    $this->actingAs($this->buyer)
        ->post(route('tienda.checkout', $this->profile->slug), [
            'public_profile_id' => $this->profile->id,
            'items' => [['producto_id' => $this->producto->id, 'cantidad' => 1]],
            'nombre_cliente' => 'Comprador Webpay',
            'metodo_pago' => 'webpay',
        ])
        ->assertRedirect();

    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->latest('id')->firstOrFail();

    expect($pedido->metodo_pago)->toBe('webpay');
});

test('la ruta de pago del pedido crea la sesión associated al pedido', function () {
    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->create([
        'owner_id' => $this->vendor->id,
        'user_id' => $this->vendor->id,
        'public_profile_id' => $this->profile->id,
        'cliente_id' => $this->buyer->id,
        'numero_pedido' => 'PED-WEBPAY-001',
        'estado' => 'pendiente',
        'nombre_cliente' => 'Comprador Webpay',
        'total' => 10000,
        'metodo_pago' => 'webpay',
    ]);

    $this->actingAs($this->buyer)
        ->get(route('webpay.pay.pedido', ['pedido' => $pedido->id]))
        ->assertOk()
        ->assertViewHas('token', 'mock-token');

    $session = PaymentSession::withoutGlobalScope(BusinessScope::class)
        ->where('token', 'mock-token')
        ->firstOrFail();

    expect($session->metadata['pedido_id'])->toBe($pedido->id)
        ->and((float) $session->amount)->toBe(10000.0);

    $this->assertDatabaseHas('webpay_transactions', [
        'token' => 'mock-token',
        'status' => 'pending',
        'amount' => 10000,
    ]);
});

test('un comprador no puede iniciar el pago del pedido de otro cliente', function () {
    $otherBuyer = User::factory()->create();

    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->create([
        'owner_id' => $this->vendor->id,
        'user_id' => $this->vendor->id,
        'public_profile_id' => $this->profile->id,
        'cliente_id' => $otherBuyer->id,
        'numero_pedido' => 'PED-WEBPAY-002',
        'estado' => 'pendiente',
        'nombre_cliente' => 'Otro comprador',
        'total' => 10000,
        'metodo_pago' => 'webpay',
    ]);

    $this->actingAs($this->buyer)
        ->get(route('webpay.pay.pedido', ['pedido' => $pedido->id]))
        ->assertForbidden();
});
