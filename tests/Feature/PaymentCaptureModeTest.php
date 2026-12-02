<?php

use App\Models\PaymentConfig;
use App\Models\User;
use App\Services\PaymentGatewayResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.web-settings.edit', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.web-settings.viewAny', 'guard_name' => 'web']);

    $this->user = User::factory()->create();
    $this->user->assignRole('Master');
    $this->user->givePermissionTo([
        'admin.web-settings.edit',
        'admin.web-settings.viewAny',
    ]);

    $this->resolver = app(PaymentGatewayResolver::class);
});

function masterConfig(array $attributes = []): PaymentConfig
{
    $master = User::whereHas('roles', fn ($q) => $q->where('name', 'Master'))->first();

    return PaymentConfig::withoutGlobalScopes()->create(array_merge([
        'owner_id' => $master->id,
        'environment' => 'integration',
        'is_active' => false,
        'paypal_mode' => 'sandbox',
        'paypal_active' => false,
        'paypal_client_id' => 'paypal-client-id',
        'paypal_client_secret' => 'paypal-secret',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => false,
        'mercadopago_public_key' => 'mp-public',
        'mercadopago_access_token' => 'mp-token',
    ], $attributes));
}

test('resolver returns single mode with default gateway when no master config exists', function () {
    $states = $this->resolver->captureStates(null);

    expect($states['mode'])->toBe('single');
    expect($states['default'])->toBeNull();
    expect($states['available'])->toBe([]);
});

test('resolver returns available gateways when all are configured and active', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'single',
        'payment_default_gateway' => 'paypal',
        'is_active' => true,
        'paypal_active' => true,
        'mercadopago_active' => true,
    ]);

    $states = $this->resolver->captureStates($config);

    expect($states['available'])->toContain('paypal');
    expect($states['available'])->toContain('mercadopago');
    expect($states['available'])->not->toContain('webpay'); // api_key/commerce_code missing
});

test('resolveCaptureGateway in single mode returns the default gateway', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'single',
        'payment_default_gateway' => 'mercadopago',
        'is_active' => true,
        'mercadopago_active' => true,
        'paypal_active' => true,
    ]);

    $gateway = $this->resolver->resolveCaptureGateway($config);

    expect($gateway)->toBe('mercadopago');
});

test('resolveCaptureGateway in multiple mode returns the requested gateway when available', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'multiple',
        'payment_default_gateway' => 'paypal',
        'is_active' => true,
        'webpay_active' => true,
        'commerce_code' => 'TEST123',
        'api_key' => 'TESTKEY',
        'paypal_active' => true,
    ]);

    $gateway = $this->resolver->resolveCaptureGateway($config, 'webpay');

    expect($gateway)->toBe('webpay');
});

test('resolveCaptureGateway in multiple mode falls back to default when requested is unavailable', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'multiple',
        'payment_default_gateway' => 'paypal',
        'is_active' => true,
        'paypal_active' => true,
    ]);

    $gateway = $this->resolver->resolveCaptureGateway($config, 'webpay');

    expect($gateway)->toBe('paypal');
});

test('capture settings endpoint saves mode and default gateway', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'single',
        'payment_default_gateway' => 'paypal',
        'is_active' => true,
        'paypal_active' => true,
        'mercadopago_active' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->putJson(route('configuracion-web.gateway-settings.capture'), [
            'payment_capture_mode' => 'multiple',
            'payment_default_gateway' => 'mercadopago',
        ]);

    $response->assertSuccessful();
    $this->assertDatabaseHas('payment_configs', [
        'id' => $config->id,
        'payment_capture_mode' => 'multiple',
        'payment_default_gateway' => 'mercadopago',
    ]);
});

test('capture settings endpoint rejects default gateway that is not available', function () {
    $config = masterConfig([
        'payment_capture_mode' => 'single',
        'payment_default_gateway' => 'paypal',
        'is_active' => true,
        'paypal_active' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->putJson(route('configuracion-web.gateway-settings.capture'), [
            'payment_capture_mode' => 'multiple',
            'payment_default_gateway' => 'webpay', // not configured
        ]);

    $response->assertStatus(422);
});
