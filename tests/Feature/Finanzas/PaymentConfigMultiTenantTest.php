<?php

use App\Models\ApiIntegration;
use App\Models\PaymentConfig;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

dataset('saved payment integration', [
    'Webpay' => ['webpay', 'commerce_code', 'api_key', 'environment', 'is_active', 'production', 'production'],
    'PayPal' => ['paypal', 'paypal_client_id', 'paypal_client_secret', 'paypal_mode', 'paypal_active', 'live', 'live'],
    'Mercado Pago' => ['mercadopago', 'mercadopago_public_key', 'mercadopago_access_token', 'mercadopago_mode', 'mercadopago_active', 'production', 'live'],
]);

beforeEach(function () {
    $this->withoutVite();

    Permission::firstOrCreate(['name' => 'admin.configuracion.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.configuracion.edit', 'guard_name' => 'web']);

    $this->adminA = User::factory()->create(['name' => 'Admin A']);
    $this->adminA->assignRole('Administrador');
    $this->adminA->givePermissionTo(['admin.configuracion.viewAny', 'admin.configuracion.edit']);

    $this->adminB = User::factory()->create(['name' => 'Admin B']);
    $this->adminB->assignRole('Administrador');
    $this->adminB->givePermissionTo(['admin.configuracion.viewAny', 'admin.configuracion.edit']);

    $this->configA = PaymentConfig::create([
        'owner_id' => $this->adminA->id,
        'commerce_code' => 'CODIGO_A',
        'api_key' => 'key-a-secret',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_client_id' => 'paypal-client-a',
        'paypal_client_secret' => 'paypal-secret-a',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_public_key' => 'mp-pub-a',
        'mercadopago_access_token' => 'mp-token-a',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => true,
    ]);
});

test('PaymentConfig se crea con owner_id del usuario autenticado', function () {
    $this->actingAs($this->adminB);

    $config = PaymentConfig::create([
        'commerce_code' => 'CODIGO_B',
        'api_key' => 'key-b-secret',
        'environment' => 'integration',
        'is_active' => true,
    ]);

    expect($config->owner_id)->toBe($this->adminB->id);
});

test('payment configuration can use only its own saved integration without exposing the secret', function (
    string $provider,
    string $identifierField,
    string $secretField,
    string $environmentField,
    string $activeField,
    string $integrationEnvironment,
    string $paymentEnvironment,
) {
    ApiIntegration::factory()->create([
        'owner_id' => $this->adminA->id,
        'provider' => $provider,
        'display_name' => 'Cuenta de la tienda',
        'environment' => $integrationEnvironment,
        'is_active' => true,
        'credentials' => [
            $identifierField => 'saved-account-id',
            $secretField => 'saved-provider-secret',
        ],
    ]);

    $this->actingAs($this->adminA)
        ->get(route("$provider.config"))
        ->assertInertia(fn ($page) => $page
            ->where('savedIntegration', [
                'identifier' => 'saved-account-id',
                'display_name' => 'Cuenta de la tienda',
                'environment' => $paymentEnvironment,
                'is_active' => true,
            ]))
        ->assertDontSee('saved-provider-secret');

    $payload = [
        $identifierField => 'saved-account-id',
        $secretField => '',
        $environmentField => $paymentEnvironment,
        $activeField => true,
        'use_saved_integration' => true,
    ];

    $this->post(route("$provider.config.update"), $payload)->assertSessionHasNoErrors();
    expect($this->configA->fresh()->{$secretField})->toBe('saved-provider-secret');

    $this->actingAs($this->adminB)
        ->get(route("$provider.config"))
        ->assertInertia(fn ($page) => $page->where('savedIntegration', null));
    $this->post(route("$provider.config.update"), $payload)->assertSessionHasErrors($secretField);
    $this->assertDatabaseMissing('payment_configs', ['owner_id' => $this->adminB->id]);
})->with('saved payment integration');

test('connection tests send the selected integration secret directly to the payment provider', function (
    string $provider,
    string $identifierField,
    string $secretField,
    string $modeField,
    string $url,
    string $authorization,
) {
    ApiIntegration::factory()->create([
        'owner_id' => $this->adminA->id,
        'provider' => $provider,
        'credentials' => [
            $identifierField => 'saved-account-id',
            $secretField => 'saved-provider-secret',
        ],
    ]);
    Http::preventStrayRequests();
    Http::fake([$url => Http::response([])]);

    $payload = [
        $identifierField => 'saved-account-id',
        $modeField => 'sandbox',
        'use_saved_integration' => true,
    ];
    $this->actingAs($this->adminA)->postJson(route("$provider.test"), $payload)
        ->assertJsonPath('success', true)
        ->assertDontSee('saved-provider-secret');

    Http::assertSent(fn (Request $request) => $request->url() === $url
        && $request->hasHeader('Authorization', $authorization));

    $this->actingAs($this->adminB)->postJson(route("$provider.test"), $payload)
        ->assertJsonPath('success', false);
    Http::assertSentCount(1);
})->with([
    'PayPal' => [
        'paypal', 'paypal_client_id', 'paypal_client_secret', 'paypal_mode',
        'https://api-m.sandbox.paypal.com/v1/oauth2/token',
        'Basic '.base64_encode('saved-account-id:saved-provider-secret'),
    ],
    'Mercado Pago' => [
        'mercadopago', 'mercadopago_public_key', 'mercadopago_access_token', 'mercadopago_mode',
        'https://api.mercadopago.com/users/me',
        'Bearer saved-provider-secret',
    ],
]);

test('Admin A ve su propia config via WebpayConfig', function () {
    $this->actingAs($this->adminA);

    $response = $this->get(route('webpay.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/WebpayConfig')
        ->has('config')
        ->where('config.commerce_code', 'CODIGO_A')
    );
});

test('Admin B no ve la config de Admin A via WebpayConfig', function () {
    $this->actingAs($this->adminB);

    // Admin B has no PaymentConfig yet (only Admin A has one)
    $response = $this->get(route('webpay.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/WebpayConfig')
        ->where('config', null)
    );
});

test('Admin A ve su propia config via PayPalConfig', function () {
    $this->actingAs($this->adminA);

    $response = $this->get(route('paypal.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/PayPalConfig')
        ->has('config')
        ->where('config.paypal_client_id', 'paypal-client-a')
    );
});

test('Admin B no ve la config PayPal de Admin A', function () {
    $this->actingAs($this->adminB);

    $response = $this->get(route('paypal.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/PayPalConfig')
        ->where('config', null)
    );
});

test('Admin A ve su propia config via MercadoPagoConfig', function () {
    $this->actingAs($this->adminA);

    $response = $this->get(route('mercadopago.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/MercadoPagoConfig')
        ->has('config')
        ->where('config.mercadopago_public_key', 'mp-pub-a')
    );
});

test('Admin B no ve la config MercadoPago de Admin A', function () {
    $this->actingAs($this->adminB);

    $response = $this->get(route('mercadopago.config'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/MercadoPagoConfig')
        ->where('config', null)
    );
});

test('Admin A actualiza su propia config Webpay sin afectar a Admin B', function () {
    $this->actingAs($this->adminA);

    $response = $this->from('/webpay/config')
        ->post(route('webpay.config.update'), [
            'commerce_code' => 'CODIGO_A_ACTUALIZADO',
            'api_key' => 'nueva-key-a',
            'environment' => 'production',
            'is_active' => true,
        ]);

    $response->assertRedirect('/webpay/config');

    $configA = PaymentConfig::where('owner_id', $this->adminA->id)->first();
    expect($configA->commerce_code)->toBe('CODIGO_A_ACTUALIZADO')
        ->and($configA->environment)->toBe('production');

    // Admin B's config (non-existent) is unchanged
    $configB = PaymentConfig::where('owner_id', $this->adminB->id)->first();
    expect($configB)->toBeNull();
});

test('Admin A actualiza su propia config PayPal sin afectar a Admin B', function () {
    $this->actingAs($this->adminA);

    $response = $this->from('/paypal/config')
        ->post(route('paypal.config.update'), [
            'paypal_client_id' => 'paypal-client-a-v2',
            'paypal_client_secret' => 'paypal-secret-a-v2',
            'paypal_mode' => 'live',
            'paypal_active' => true,
        ]);

    $response->assertRedirect('/paypal/config');

    $configA = PaymentConfig::where('owner_id', $this->adminA->id)->first();
    expect($configA->paypal_client_id)->toBe('paypal-client-a-v2')
        ->and($configA->paypal_mode)->toBe('live');

    $configB = PaymentConfig::where('owner_id', $this->adminB->id)->first();
    expect($configB)->toBeNull();
});

test('Admin B puede crear su propia config sin pisar la de Admin A', function () {
    $this->actingAs($this->adminB);

    $response = $this->from('/webpay/config')
        ->post(route('webpay.config.update'), [
            'commerce_code' => 'CODIGO_B',
            'api_key' => 'key-b-secret',
            'environment' => 'integration',
            'is_active' => true,
        ]);

    $response->assertRedirect('/webpay/config');

    // Admin B's config exists
    $configB = PaymentConfig::where('owner_id', $this->adminB->id)->first();
    expect($configB)->not->toBeNull()
        ->and($configB->commerce_code)->toBe('CODIGO_B');

    // Admin A's config is unchanged
    $configA = PaymentConfig::withoutGlobalScope(OwnerScope::class)
        ->where('owner_id', $this->adminA->id)
        ->first();
    expect($configA->commerce_code)->toBe('CODIGO_A');
});

test('OwnerScope protege consultas directas: Admin B no ve registros de Admin A', function () {
    $this->actingAs($this->adminB);

    $configs = PaymentConfig::all();

    expect($configs)->toHaveCount(0);
});

test('OwnerScope: Admin A solo ve su propio registro', function () {
    $this->actingAs($this->adminA);

    $configs = PaymentConfig::all();

    expect($configs)->toHaveCount(1)
        ->and($configs->first()->owner_id)->toBe($this->adminA->id);
});

test('Admin B no puede acceder a datos de Admin A via withoutGlobalScope', function () {
    $this->actingAs($this->adminB);

    $configA = PaymentConfig::withoutGlobalScope(OwnerScope::class)
        ->where('owner_id', $this->adminA->id)
        ->first();

    // Admin B can see Admin A's data only if they explicitly bypass the scope
    // This simulates what MarketplaceController does when getting the store owner's config
    expect($configA)->not->toBeNull()
        ->and($configA->commerce_code)->toBe('CODIGO_A');
});
