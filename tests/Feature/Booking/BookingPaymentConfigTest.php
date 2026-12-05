<?php

use App\Models\PaymentConfig;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function bookingStore(array $overrides = []): PublicProfile
{
    $owner = User::factory()->create();

    return PublicProfile::factory()->create(array_merge([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'is_active' => true,
    ], $overrides));
}

test('booking expone los flags de cada pasarela de forma independiente', function () {
    $store = bookingStore();

    PaymentConfig::create([
        'owner_id' => $store->owner_id,
        'commerce_code' => 'WEBPAY-TEST',
        'api_key' => 'test-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_active' => false,
        'mercadopago_active' => true,
    ]);

    $this->withoutVite()
        ->get(route('booking.show', $store->slug))
        ->assertInertia(fn ($page) => $page
            ->where('paymentConfig.webpay_active', true)
            ->where('paymentConfig.paypal_active', false)
            ->where('paymentConfig.mercadopago_active', true));
});

test('booking no muestra ninguna pasarela cuando el tenant no tiene configuración', function () {
    $store = bookingStore();

    $this->withoutVite()
        ->get(route('booking.show', $store->slug))
        ->assertInertia(fn ($page) => $page
            ->where('paymentConfig.webpay_active', false)
            ->where('paymentConfig.paypal_active', false)
            ->where('paymentConfig.mercadopago_active', false));
});

test('booking permite paypal aunque webpay esté desactivado', function () {
    $store = bookingStore();

    PaymentConfig::create([
        'owner_id' => $store->owner_id,
        'commerce_code' => 'WEBPAY-TEST',
        'api_key' => 'test-api-key',
        'environment' => 'integration',
        'is_active' => false,
        'paypal_client_id' => 'paypal-client',
        'paypal_client_secret' => 'paypal-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
    ]);

    $this->withoutVite()
        ->get(route('booking.show', $store->slug))
        ->assertInertia(fn ($page) => $page
            ->where('paymentConfig.webpay_active', false)
            ->where('paymentConfig.paypal_active', true));
});
