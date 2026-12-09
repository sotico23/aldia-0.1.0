<?php

use App\Enums\PaymentStatus;
use App\Models\PaymentConfig;
use App\Models\Pedido;
use App\Models\User;
use App\Services\CheckoutPaymentService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $owner = User::factory()->create();
    PaymentConfig::create([
        'commerce_code' => 'WEBPAY-TEST',
        'api_key' => 'test-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'owner_id' => $owner->id,
        'mercadopago_active' => true,
        'mercadopago_access_token' => 'test-access-token',
        'mercadopago_mode' => 'sandbox',
    ]);
    $this->pedido = Pedido::factory()->create(['owner_id' => $owner->id, 'user_id' => $owner->id]);

    Http::fake([
        'api.mercadopago.com/checkout/preferences' => Http::response([
            'id' => 'PREF-ONE',
            'sandbox_init_point' => 'https://mp.test/checkout',
        ]),
    ]);

    app(CheckoutPaymentService::class)->initiate($this->pedido, 'mercadopago');
    $this->returnUrls = Http::recorded()->sole()[0]->data()['back_urls'];
});

test('a verified payment outcome consumes the checkout return credential', function () {
    $this->get($this->returnUrls['failure'])->assertRedirect();
    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Failed);

    $this->get($this->returnUrls['success'])->assertForbidden();
    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Failed);
});

test('a checkout return expires', function () {
    $this->travel(7)->hours();
    $this->get($this->returnUrls['failure'])->assertForbidden();

    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Created);
});

test('a checkout return is invalid after the order changes owners', function () {
    $otherOwner = User::factory()->create();
    $this->pedido->update(['owner_id' => $otherOwner->id]);

    $this->get($this->returnUrls['failure'])->assertForbidden();

    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Created);
});

test('a return without a checkout credential is rejected', function () {
    $this->get(route('api.marketplace.payment.return'))->assertForbidden();

    expect($this->pedido->fresh()->payment_status)->toBe(PaymentStatus::Created);
});
