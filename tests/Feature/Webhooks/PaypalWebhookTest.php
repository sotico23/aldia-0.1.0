<?php

use App\Enums\PaymentStatus;
use App\Models\PaymentConfig;
use App\Models\Pedido;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);

    $this->master = User::factory()->create();
    $this->master->assignRole('Master');

    config(['services.paypal.webhook_id' => 'test-webhook-id']);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => function ($request) {
            $transmissionId = (string) ($request['transmission_id'] ?? '');

            return Http::response([
                'verification_status' => str_starts_with($transmissionId, 'bad-') ? 'FAILURE' : 'VERIFIED',
            ]);
        },
    ]);

    PaymentConfig::create([
        'owner_id' => $this->master->id,
        'commerce_code' => 'PP-TEST',
        'api_key' => 'test-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_client_id' => 'test-client-id',
        'paypal_client_secret' => 'test-client-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
    ]);
});

function paypalHeaders(?string $transmissionId = null): array
{
    return [
        'PAYPAL-TRANSMISSION-ID' => $transmissionId ?? 'txn-'.fake()->uuid(),
        'PAYPAL-TRANSMISSION-TIME' => now()->toIso8601String(),
        'PAYPAL-TRANSMISSION-SIG' => 'sig_'.fake()->sha1(),
        'PAYPAL-CERT-URL' => 'https://api.paypal.com/cert',
        'PAYPAL-AUTH-ALGO' => 'SHA256WithRSA',
    ];
}

it('accepts paypal payment capture completed webhook', function () {
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => 'CAPTURE-'.fake()->uuid(),
            'amount' => [
                'value' => '100.00',
                'currency_code' => 'USD',
            ],
            'status' => 'COMPLETED',
        ],
        'summary' => 'Payment completed',
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'ok']);

    $this->assertDatabaseHas('transactions', [
        'gateway' => 'paypal',
        'amount' => 100.00,
        'type' => 'customer_payment',
        'status' => 'approved',
    ]);
});

it('accepts paypal subscription activated webhook', function () {
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'BILLING.SUBSCRIPTION.ACTIVATED',
        'resource' => [
            'id' => 'SUB-'.fake()->uuid(),
            'status' => 'ACTIVE',
        ],
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'ok']);
});

it('accepts paypal subscription cancelled webhook', function () {
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'BILLING.SUBSCRIPTION.CANCELLED',
        'resource' => [
            'id' => 'SUB-'.fake()->uuid(),
            'status' => 'CANCELLED',
        ],
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'ok']);
});

it('accepts paypal payment failed webhook', function () {
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.DENIED',
        'resource' => [
            'id' => 'CAPTURE-'.fake()->uuid(),
            'amount' => [
                'value' => '50.00',
                'currency_code' => 'USD',
            ],
            'status' => 'DENIED',
        ],
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'ok']);

    $this->assertDatabaseHas('transactions', [
        'gateway' => 'paypal',
        'amount' => 50.00,
        'type' => 'customer_payment',
        'status' => 'failed',
    ]);
});

it('ignores duplicate paypal webhooks', function () {
    $eventId = 'WH-DUP-'.fake()->uuid();
    Cache::put('paypal_webhook_'.$eventId, true, 3600);

    $payload = [
        'id' => $eventId,
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => 'CAPTURE-'.fake()->uuid(),
            'amount' => ['value' => '50.00', 'currency_code' => 'USD'],
            'status' => 'COMPLETED',
        ],
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'duplicate_ignored']);
});

it('usa el webhook_id del tenant para verificar la firma', function () {
    config(['services.paypal.webhook_id' => null]);

    PaymentConfig::withoutGlobalScope(OwnerScope::class)
        ->where('owner_id', $this->master->id)
        ->firstOrFail()
        ->update(['paypal_webhook_id' => 'webhook-del-tenant']);

    $payload = [
        'id' => 'WH-TENANT-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => 'CAPTURE-'.fake()->uuid(),
            'amount' => ['value' => '10.00', 'currency_code' => 'USD'],
            'status' => 'COMPLETED',
        ],
    ];

    $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders())->assertOk();

    Http::assertSent(fn ($request): bool => $request['webhook_id'] === 'webhook-del-tenant');
});

it('rechaza el webhook cuando no hay webhook_id configurado', function () {
    config(['services.paypal.webhook_id' => null]);

    $payload = [
        'id' => 'WH-NO-ID-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => ['id' => 'CAPTURE-'.fake()->uuid()],
    ];

    $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders())
        ->assertStatus(400);
});

it('acepta una captura en USD para un pedido registrado en CLP', function () {
    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->create([
        'owner_id' => $this->master->id,
        'user_id' => $this->master->id,
        'numero_pedido' => 'PED-WEBHOOK-CLP',
        'estado' => 'pendiente',
        'nombre_cliente' => 'Cliente CLP',
        'total' => 10000,
        'subtotal' => 10000,
        'metodo_pago' => 'paypal',
        'payment_status' => 'created',
        'currency' => 'CLP',
    ]);

    $payload = [
        'id' => 'WH-CLP-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => 'CAPTURE-CLP-'.fake()->uuid(),
            'custom_id' => 'PED-WEBHOOK-CLP',
            'amount' => ['value' => '11.00', 'currency_code' => 'USD'],
            'status' => 'COMPLETED',
        ],
    ];

    $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders())->assertOk();

    expect($pedido->fresh()->payment_status)->toBe(PaymentStatus::Completed);
});

it('handles unknown paypal webhook event type gracefully', function () {
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'UNKNOWN.EVENT.TYPE',
        'resource' => ['id' => 'RES-'.fake()->uuid()],
    ];

    $response = $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders());

    $response->assertOk();
    $response->assertJson(['status' => 'ignored']);
});

it('does not poison deduplication cache when paypal signature verification fails', function () {
    $captureId = 'CAPTURE-'.fake()->uuid();
    $payload = [
        'id' => 'WH-'.fake()->uuid(),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => $captureId,
            'amount' => ['value' => '15.00', 'currency_code' => 'USD'],
            'status' => 'COMPLETED',
        ],
    ];

    $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders('bad-'.fake()->uuid()))
        ->assertStatus(400);

    $this->postJson(route('webhooks.paypal'), $payload, paypalHeaders())
        ->assertOk()
        ->assertJson(['status' => 'ok']);

    $this->assertDatabaseHas('transactions', [
        'gateway' => 'paypal',
        'gateway_transaction_id' => $captureId,
        'status' => 'approved',
    ]);
});
