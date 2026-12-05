<?php

use App\Models\PaymentConfig;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function paymentMethodsStore(array $overrides = []): PublicProfile
{
    $owner = User::factory()->create();

    return PublicProfile::factory()->create(array_merge([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'slug' => 'tienda-metodos',
        'is_active' => true,
    ], $overrides));
}

function paymentMethodsProduct(PublicProfile $store): Producto
{
    return Producto::factory()->create([
        'user_id' => $store->user_id,
        'owner_id' => $store->owner_id,
        'public_profile_id' => $store->id,
        'precio_venta' => 10000,
        'activo' => true,
        'mostrar_en_perfil' => true,
    ]);
}

function paymentMethodsConfig(int $ownerId, array $overrides = []): PaymentConfig
{
    return PaymentConfig::create(array_merge([
        'owner_id' => $ownerId,
        'commerce_code' => 'WEBPAY-TEST',
        'api_key' => 'api-key-secreto',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_client_id' => 'paypal-client-id',
        'paypal_client_secret' => 'paypal-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'paypal_webhook_id' => 'webhook-secreto',
        'mercadopago_public_key' => 'mp-public-key',
        'mercadopago_access_token' => 'mp-token-secreto',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => true,
    ], $overrides));
}

test('el endpoint público devuelve los métodos disponibles sin exponer credenciales', function () {
    $store = paymentMethodsStore();
    paymentMethodsConfig($store->owner_id, [
        'paypal_active' => false,
        'mercadopago_active' => true,
    ]);

    $this->getJson('/api/v1/marketplace/stores/'.$store->slug.'/payment-methods')
        ->assertOk()
        ->assertJsonPath('methods.0.id', 'efectivo')
        ->assertJsonPath('methods.0.enabled', true)
        ->assertJsonPath('methods.2.id', 'webpay')
        ->assertJsonPath('methods.2.enabled', true)
        ->assertJsonPath('methods.3.id', 'paypal')
        ->assertJsonPath('methods.3.enabled', false)
        ->assertJsonPath('methods.4.id', 'mercadopago')
        ->assertJsonPath('methods.4.enabled', true)
        ->assertJsonMissing(['api-key-secreto', 'paypal-secret', 'mp-token-secreto', 'webhook-secreto']);
});

test('el endpoint respeta la configuración de la plataforma cuando el tenant la usa', function () {
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    $master = User::factory()->create();
    $master->assignRole('Master');

    $store = paymentMethodsStore();
    paymentMethodsConfig($master->id, [
        'is_active' => false,
        'paypal_active' => true,
        'mercadopago_active' => false,
    ]);
    paymentMethodsConfig($store->owner_id, [
        'use_platform_config' => true,
        'platform_gateways' => ['paypal'],
    ]);

    $this->getJson('/api/v1/marketplace/stores/'.$store->slug.'/payment-methods')
        ->assertOk()
        ->assertJsonPath('methods.2.enabled', false)
        ->assertJsonPath('methods.3.enabled', true)
        ->assertJsonPath('methods.4.enabled', false);
});

test('la API normaliza los alias de la APK y valida contra la configuración del tenant', function () {
    $store = paymentMethodsStore();
    $product = paymentMethodsProduct($store);
    paymentMethodsConfig($store->owner_id, [
        'is_active' => false,
        'paypal_active' => false,
        'mercadopago_active' => true,
    ]);

    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $store->id,
        'nombre_cliente' => 'Cliente APK',
        'metodo_pago' => 'Mercado Pago',
        'items' => [['producto_id' => $product->id, 'cantidad' => 1]],
    ])->assertCreated()->assertJsonPath('order.metodo_pago', 'mercadopago');

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $store->id,
        'nombre_cliente' => 'Cliente APK',
        'metodo_pago' => 'Tarjeta de crédito',
        'items' => [['producto_id' => $product->id, 'cantidad' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('metodo_pago');
});

test('la API acepta tarjetas como webpay cuando la tienda tiene webpay activo', function () {
    $store = paymentMethodsStore();
    $product = paymentMethodsProduct($store);
    paymentMethodsConfig($store->owner_id, [
        'paypal_active' => false,
        'mercadopago_active' => false,
    ]);

    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $store->id,
        'nombre_cliente' => 'Cliente APK',
        'metodo_pago' => 'Tarjeta de débito',
        'items' => [['producto_id' => $product->id, 'cantidad' => 1]],
    ])->assertCreated()->assertJsonPath('order.metodo_pago', 'webpay');
});
