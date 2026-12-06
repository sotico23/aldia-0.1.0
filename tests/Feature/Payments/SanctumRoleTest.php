<?php

use App\Models\PaymentConfig;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
});

test('resolveForOwner funciona con el guard sanctum activo', function () {
    $master = User::factory()->create();
    $master->assignRole('Master');

    $tenant = User::factory()->create();

    PaymentConfig::create([
        'owner_id' => $master->id,
        'commerce_code' => 'MASTER-WEBPAY',
        'api_key' => 'master-key',
        'environment' => 'integration',
        'is_active' => true,
    ]);
    PaymentConfig::create([
        'owner_id' => $tenant->id,
        'use_platform_config' => true,
    ]);

    Auth::shouldUse('sanctum');

    $config = PaymentConfig::resolveForOwner($tenant->id);

    expect($config)->not->toBeNull()
        ->and($config->owner_id)->toBe($master->id)
        ->and($config->commerce_code)->toBe('MASTER-WEBPAY');
});

test('la API crea un pedido con webpay usando la configuración de la plataforma', function () {
    $master = User::factory()->create();
    $master->assignRole('Master');

    PaymentConfig::create([
        'owner_id' => $master->id,
        'commerce_code' => 'MASTER-WEBPAY',
        'api_key' => 'master-key',
        'environment' => 'integration',
        'is_active' => true,
    ]);

    $owner = User::factory()->create();
    PaymentConfig::create([
        'owner_id' => $owner->id,
        'use_platform_config' => true,
    ]);

    $store = PublicProfile::factory()->create([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'slug' => 'tienda-sanctum',
        'is_active' => true,
    ]);

    $product = Producto::factory()->create([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'public_profile_id' => $store->id,
        'precio_venta' => 10000,
        'activo' => true,
    ]);

    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $store->id,
        'nombre_cliente' => 'Cliente APK',
        'metodo_pago' => 'webpay',
        'items' => [['producto_id' => $product->id, 'cantidad' => 1]],
    ])->assertCreated()->assertJsonPath('order.metodo_pago', 'webpay');
});
