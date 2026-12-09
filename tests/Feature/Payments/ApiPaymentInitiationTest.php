<?php

use App\Enums\PaymentStatus;
use App\Models\PaymentConfig;
use App\Models\PaymentSession;
use App\Models\Pedido;
use App\Models\PublicProfile;
use App\Models\User;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use App\Services\WebpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->buyer = User::factory()->create();
    $this->otherBuyer = User::factory()->create();

    $this->store = PublicProfile::factory()->create([
        'user_id' => $this->owner->id,
        'owner_id' => $this->owner->getOwnerId(),
        'is_active' => true,
        'slug' => 'tienda-api-pagos',
    ]);

    $this->config = PaymentConfig::create([
        'owner_id' => $this->owner->getOwnerId(),
        'commerce_code' => 'WEBPAY-TEST',
        'api_key' => 'api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_client_id' => 'paypal-client',
        'paypal_client_secret' => 'paypal-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_public_key' => 'mp-public',
        'mercadopago_access_token' => 'mp-token',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => true,
    ]);

    $this->pedido = Pedido::withoutGlobalScope(OwnerScope::class)->create([
        'owner_id' => $this->owner->getOwnerId(),
        'user_id' => $this->owner->id,
        'public_profile_id' => $this->store->id,
        'cliente_id' => $this->buyer->id,
        'numero_pedido' => 'PED-API-001',
        'estado' => 'pendiente',
        'nombre_cliente' => 'Cliente APK',
        'total' => 10000,
        'subtotal' => 10000,
        'metodo_pago' => 'mercadopago',
    ]);

    Sanctum::actingAs($this->buyer);
});

test('la API crea una preferencia de Mercado Pago y devuelve la url de pago', function () {
    Http::fake([
        'api.mercadopago.com/checkout/preferences' => Http::response([
            'id' => 'PREF-123',
            'sandbox_init_point' => 'https://mp.test/checkout',
            'init_point' => 'https://mp.test/checkout',
        ]),
    ]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'mercadopago',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('payment_id', 'PREF-123')
        ->assertJsonPath('redirect_url', 'https://mp.test/checkout');

    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Created)
        ->and($this->pedido->fresh()->payment_id)->toBe('PREF-123');

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return str_contains($request->url(), 'checkout/preferences')
            && str_contains($data['back_urls']['success'], '/api/v1/marketplace/payments/return')
            && $data['external_reference'] === 'PED-API-001';
    });
});

test('la API crea una orden de PayPal y devuelve la url de aprobación', function () {
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'ORDER-123',
            'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/approve']],
        ]),
    ]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'paypal',
    ])->assertOk()
        ->assertJsonPath('payment_id', 'ORDER-123')
        ->assertJsonPath('redirect_url', 'https://paypal.test/approve');

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return str_contains($request->url(), '/v2/checkout/orders')
            && $data['purchase_units'][0]['custom_id'] === 'PED-API-001'
            && str_contains($data['application_context']['return_url'], '/api/v1/marketplace/payments/return');
    });
});

test('la API inicia Webpay asociando la sesión al pedido', function () {
    $this->mock(WebpayService::class, function ($mock) {
        $mock->shouldReceive('createTransaction')->andReturn(new class
        {
            public function getToken(): string
            {
                return 'api-token';
            }

            public function getUrl(): string
            {
                return 'https://webpay.test/pay';
            }
        });
    });

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'webpay',
    ])->assertOk()
        ->assertJsonPath('payment_id', 'api-token')
        ->assertJsonPath('redirect_url', 'https://webpay.test/pay');

    $session = PaymentSession::withoutGlobalScope(BusinessScope::class)
        ->where('token', 'api-token')
        ->firstOrFail();

    expect($session->metadata['pedido_id'])->toBe($this->pedido->id)
        ->and($session->metadata['api'])->toBeTrue();
});

test('la API rechaza un gateway que el tenant no tiene disponible', function () {
    $this->config->update(['paypal_active' => false]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'paypal',
    ])->assertStatus(422);
});

test('un comprador no puede pagar el pedido de otro cliente', function () {
    $this->pedido->update(['cliente_id' => $this->otherBuyer->id]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'mercadopago',
    ])->assertForbidden();
});

test('el retorno de pago redirige al deep link de la app', function () {
    config(['services.mobile.payment_scheme' => 'cl.redcliente.shop']);

    Http::fake([
        'api.mercadopago.com/checkout/preferences' => Http::response([
            'id' => 'PREF-RETURN',
            'sandbox_init_point' => 'https://mp.test/checkout',
        ]),
    ]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'mercadopago',
    ])->assertOk();

    $url = Http::recorded()->first()[0]->data()['back_urls']['success'];
    auth()->forgetGuards();
    auth()->shouldUse('web');

    $this->get($url)->assertRedirect('cl.redcliente.shop://payment?gateway=mercadopago&pedido='.$this->pedido->id.'&status=approved');
});

test('las urls de retorno usan el dominio público configurado y no APP_URL', function () {
    config([
        'services.mobile.payment_return_base_url' => 'https://redcliente.cl',
        'services.mobile.payment_scheme' => 'cl.redcliente.shop',
    ]);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'ORDER-HOST',
            'links' => [['rel' => 'approve', 'href' => 'https://sandbox.paypal.test/checkout']],
        ]),
    ]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'paypal',
    ])->assertOk();

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/v2/checkout/orders')) {
            return false;
        }

        $returnUrl = $request->data()['application_context']['return_url'] ?? '';

        return str_contains(
            $returnUrl,
            'https://redcliente.cl/api/v1/marketplace/payments/return',
        );
    });
});

test('el retorno aprobado de paypal captura el cobro y confirma el pedido', function () {
    config(['services.mobile.payment_scheme' => 'cl.redcliente.shop']);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'ORDER-API-001',
            'links' => [['rel' => 'approve', 'href' => 'https://sandbox.paypal.test/checkout']],
        ]),
        'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER-API-001/capture' => Http::response([
            'id' => 'ORDER-API-001',
            'status' => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'id' => 'CAP-001',
                    'status' => 'COMPLETED',
                    'amount' => ['value' => '3.85', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]),
    ]);

    $this->pedido->update([
        'metodo_pago' => 'paypal',
        'total' => 3500,
        'subtotal' => 3500,
    ]);

    $this->postJson('/api/v1/marketplace/orders/'.$this->pedido->id.'/payment', [
        'gateway' => 'paypal',
    ])->assertOk();

    $url = Http::recorded()->last()[0]->data()['application_context']['return_url'];
    auth()->forgetGuards();
    auth()->shouldUse('web');

    $this->get($url.'&token=UNRELATED-ORDER')->assertForbidden();
    Http::assertSentCount(2);

    $this->get($url.'&token=ORDER-API-001')
        ->assertRedirect('cl.redcliente.shop://payment?gateway=paypal&pedido='.$this->pedido->id.'&status=approved');

    $this->get($url.'&token=ORDER-API-001')->assertForbidden();
    Http::assertSentCount(4);

    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Completed)
        ->and($this->pedido->fresh()->estado)->toBe('confirmado');

    $this->assertDatabaseHas('transactions', [
        'gateway' => 'paypal',
        'gateway_transaction_id' => 'CAP-001',
        'pedido_id' => $this->pedido->id,
    ]);
});
