<?php

use App\Livewire\MarketplaceStore;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\PaymentConfig;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\TenantBankAccount;
use App\Models\TenantCryptoWallet;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function setupStoreForPaymentTests(array $profileOverrides = []): array
{
    $owner = User::factory()->create();
    $profile = PublicProfile::factory()->create(array_merge([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'slug' => 'tienda-pagos-'.$owner->id,
        'is_active' => true,
    ], $profileOverrides));

    $categoria = Categoria::factory()->create([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'public_profile_id' => $profile->id,
        'activo' => true,
        'mostrar_en_perfil' => true,
    ]);

    $producto = Producto::factory()->create([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'categoria_id' => $categoria->id,
        'public_profile_id' => $profile->id,
        'precio_venta' => 15000,
        'activo' => true,
        'mostrar_en_perfil' => true,
    ]);

    $almacen = Almacen::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'activo' => true,
    ]);

    Inventario::factory()->create([
        'producto_id' => $producto->id,
        'almacen_id' => $almacen->id,
        'owner_id' => $owner->getOwnerId(),
        'cantidad' => 10,
        'cantidad_minima' => 1,
    ]);

    return [$owner, $profile, $categoria, $producto];
}

test('el carrito solo muestra metodos activos y nunca muestra webpay o mercadopago si solo paypal esta activo', function () {
    [$owner, $profile, , $producto] = setupStoreForPaymentTests();

    // Simula el caso reportado: registro creado con is_active=true por defecto y PRESET en Webpay,
    // pero solo PayPal configurado y activo.
    PaymentConfig::create([
        'owner_id' => $owner->getOwnerId(),
        'commerce_code' => 'PRESET',
        'api_key' => 'PRESET',
        'is_active' => true,
        'paypal_client_id' => 'pp-client-id',
        'paypal_client_secret' => 'pp-client-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_active' => false,
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $profile->slug])
        ->call('agregar', $producto->id)
        ->assertViewHas('metodosPago', ['efectivo', 'transferencia', 'paypal'])
        ->assertDontSee('value="webpay"', false)
        ->assertDontSee('value="mercadopago"', false);
});

test('el carrito respeta platform_gateways cuando el tenant usa configuracion de plataforma', function () {
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    $master = User::factory()->create();
    $master->assignRole('Master');

    PaymentConfig::create([
        'owner_id' => $master->id,
        'commerce_code' => 'MASTER-CODE',
        'api_key' => 'master-secret',
        'is_active' => true,
        'paypal_client_id' => 'master-pp-id',
        'paypal_client_secret' => 'master-pp-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_public_key' => 'master-mp-pub',
        'mercadopago_access_token' => 'master-mp-token',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => true,
    ]);

    [$owner, $profile, , $producto] = setupStoreForPaymentTests();

    PaymentConfig::create([
        'owner_id' => $owner->getOwnerId(),
        'use_platform_config' => true,
        'platform_gateways' => ['paypal'],
        'platform_default_gateway' => 'paypal',
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $profile->slug])
        ->call('agregar', $producto->id)
        ->assertViewHas('metodosPago', ['efectivo', 'transferencia', 'paypal']);
});

test('la vista de categoria filtra las pasarelas activas usando PaymentGatewayResolver', function () {
    [$owner, $profile, $categoria] = setupStoreForPaymentTests();

    PaymentConfig::create([
        'owner_id' => $owner->getOwnerId(),
        'commerce_code' => 'PRESET',
        'api_key' => 'PRESET',
        'is_active' => true,
        'paypal_client_id' => 'pp-client-id',
        'paypal_client_secret' => 'pp-client-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_active' => false,
    ]);

    $this->withoutVite()
        ->get(route('marketplace.category', ['slug' => $profile->slug, 'categoria' => $categoria->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/category')
            ->where('paymentConfig.is_active', false)
            ->where('paymentConfig.paypal_active', true)
            ->where('paymentConfig.mercadopago_active', false)
        );
});

test('el tenant puede registrar multiples cuentas bancarias, QR de Binance Pay y billeteras cripto en mi-informacion', function () {
    Storage::fake('public');

    $tenant = User::factory()->create();
    $this->actingAs($tenant);

    // Registrar dos cuentas bancarias
    $this->post(route('mi-informacion.bank-accounts.store'), [
        'bank_name' => 'BancoEstado',
        'account_type' => 'Cuenta Vista / CuentaRUT',
        'account_number' => '12345678',
        'holder_name' => 'Tienda Demo SpA',
        'holder_rut' => '76.123.456-7',
        'email' => 'pagos@tiendademo.cl',
        'currency' => 'clp',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $this->post(route('mi-informacion.bank-accounts.store'), [
        'bank_name' => 'Banco de Chile',
        'account_type' => 'Cuenta Corriente',
        'account_number' => '00-123-45678-9',
        'holder_name' => 'Tienda Demo SpA',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect(TenantBankAccount::where('owner_id', $tenant->getOwnerId())->count())->toBe(2);

    // Subir QR de Binance Pay
    $this->post(route('mi-informacion.binance-pay.upsert'), [
        'pay_id' => '987654321',
        'holder_label' => 'TiendaDemoPay',
        'notes' => 'Enviar USDT por Binance Pay',
        'is_active' => true,
        'qr_image' => UploadedFile::fake()->image('binance-qr.png', 300, 300),
    ])->assertSessionHasNoErrors();

    $binance = TenantCryptoWallet::where('owner_id', $tenant->getOwnerId())
        ->where('is_binance_pay', true)
        ->first();
    expect($binance)->not->toBeNull()
        ->and($binance->pay_id)->toBe('987654321')
        ->and($binance->qr_path)->not->toBeNull();
    Storage::disk('public')->assertExists($binance->qr_path);

    // Registrar dos billeteras cripto
    $this->post(route('mi-informacion.crypto-wallets.store'), [
        'wallet_name' => 'Trust Wallet',
        'currency' => 'usdt',
        'network' => 'TRC20',
        'address' => 'TQn9Y2khEsLJW1ChVWFMSMeRDow5KcbLSE',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $this->post(route('mi-informacion.crypto-wallets.store'), [
        'wallet_name' => 'Phantom',
        'currency' => 'SOL',
        'network' => 'Solana',
        'address' => '7xKXtg2CW87d97TXJSDpbD5jBkheTqA83TZRuJosgAsU',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect(TenantCryptoWallet::where('owner_id', $tenant->getOwnerId())->where('is_binance_pay', false)->count())->toBe(2);

    $this->withoutVite()
        ->get(route('mi-informacion.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/MiInformacion')
            ->where('canManagePaymentAccounts', true)
            ->has('bankAccounts', 2)
            ->where('binancePay.pay_id', '987654321')
            ->has('cryptoWallets', 2)
        );
});

test('otro tenant y usuarios cliente o cajero no pueden modificar cuentas bancarias ni billeteras ajenas', function () {
    Role::firstOrCreate(['name' => 'Cliente', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Cajero', 'guard_name' => 'web']);

    $tenantA = User::factory()->create();
    $tenantB = User::factory()->create();

    $accountA = TenantBankAccount::factory()->create(['owner_id' => $tenantA->getOwnerId()]);
    $walletA = TenantCryptoWallet::factory()->create(['owner_id' => $tenantA->getOwnerId()]);

    // Tenant B no puede actualizar ni eliminar cuentas de Tenant A (OwnerScope oculta registros ajenos)
    $this->actingAs($tenantB)
        ->patch(route('mi-informacion.bank-accounts.update', $accountA), ['bank_name' => 'Hack'])
        ->assertNotFound();

    $this->actingAs($tenantB)
        ->delete(route('mi-informacion.crypto-wallets.destroy', $walletA))
        ->assertNotFound();

    // Cliente no puede crear ni ver gestión de cuentas de pago
    $cliente = User::factory()->create();
    $cliente->assignRole('Cliente');
    $this->actingAs($cliente)
        ->post(route('mi-informacion.bank-accounts.store'), [
            'bank_name' => 'Banco',
            'account_type' => 'Vista',
            'account_number' => '123',
            'holder_name' => 'Cliente',
        ])
        ->assertForbidden();

    // Cajero subordinado de Tenant A tampoco puede alterar cuentas del dueño
    $cajero = User::factory()->create(['creator_id' => $tenantA->id]);
    $cajero->assignRole('Cajero');
    $this->actingAs($cajero)
        ->post(route('mi-informacion.bank-accounts.store'), [
            'bank_name' => 'Banco',
            'account_type' => 'Vista',
            'account_number' => '123',
            'holder_name' => 'Cajero',
        ])
        ->assertForbidden();
});

test('el marketplace web y la API del APK shop exponen cuentas bancarias, binance pay QR y billeteras cripto', function () {
    [$owner, $profile, , $producto] = setupStoreForPaymentTests();

    TenantBankAccount::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'bank_name' => 'Santander',
        'account_type' => 'Cuenta Corriente',
        'account_number' => '99887766',
        'holder_name' => 'Comercial Norte',
        'is_active' => true,
    ]);

    TenantCryptoWallet::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'wallet_name' => 'Binance Pay',
        'currency' => 'USDT',
        'network' => 'Binance Pay',
        'pay_id' => '555444333',
        'qr_path' => 'payment-qrs/binance-demo.png',
        'is_binance_pay' => true,
        'is_active' => true,
    ]);

    TenantCryptoWallet::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'wallet_name' => 'MetaMask',
        'currency' => 'USDT',
        'network' => 'ERC20',
        'address' => '0x71C7656EC7ab88b098defB751B7401B5f6d8976F',
        'is_binance_pay' => false,
        'is_active' => true,
    ]);

    $buyer = User::factory()->create();

    // Storefront Livewire incluye binance_pay y cripto junto a efectivo y transferencia
    Livewire::actingAs($buyer)
        ->test(MarketplaceStore::class, ['slug' => $profile->slug])
        ->call('agregar', $producto->id)
        ->assertViewHas('metodosPago', ['efectivo', 'transferencia', 'binance_pay', 'cripto'])
        ->assertSee('99887766')
        ->assertSee('555444333')
        ->assertSee('0x71C7656EC7ab88b098defB751B7401B5f6d8976F');

    // APK Shop /payment-methods expone métodos + detalles completos
    $this->getJson("/api/v1/marketplace/stores/{$profile->slug}/payment-methods")
        ->assertOk()
        ->assertJsonPath('methods.0.id', 'efectivo')
        ->assertJsonPath('methods.1.id', 'transferencia')
        ->assertJsonPath('methods.1.bank_accounts.0.account_number', '99887766')
        ->assertJsonPath('methods.2.id', 'webpay')
        ->assertJsonPath('methods.2.enabled', false)
        ->assertJsonPath('methods.5.id', 'binance_pay')
        ->assertJsonPath('methods.5.enabled', true)
        ->assertJsonPath('methods.6.id', 'cripto')
        ->assertJsonPath('methods.6.enabled', true)
        ->assertJsonPath('bank_accounts.0.bank_name', 'Santander')
        ->assertJsonPath('binance_pay.pay_id', '555444333')
        ->assertJsonPath('crypto_wallets.0.wallet_name', 'MetaMask');

    // APK Shop /stores/{slug} también incluye payment_methods y payment_details
    $this->getJson("/api/v1/marketplace/stores/{$profile->slug}")
        ->assertOk()
        ->assertJsonPath('payment_details.bank_accounts.0.account_number', '99887766')
        ->assertJsonPath('payment_details.binance_pay.pay_id', '555444333')
        ->assertJsonPath('payment_details.crypto_wallets.0.network', 'ERC20');

    // APK Shop permite crear pedidos pagando con Binance Pay o Cripto cuando están activos
    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $profile->id,
        'nombre_cliente' => 'Comprador Cripto',
        'metodo_pago' => 'Binance Pay',
        'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated()
        ->assertJsonPath('order.metodo_pago', 'binance_pay')
        ->assertJsonPath('order.payment_details.binance_pay.pay_id', '555444333');

    $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $profile->id,
        'nombre_cliente' => 'Comprador Web3',
        'metodo_pago' => 'Cripto',
        'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated()
        ->assertJsonPath('order.metodo_pago', 'cripto')
        ->assertJsonPath('order.payment_details.crypto_wallets.0.wallet_name', 'MetaMask');

    // Checkout web rechaza webpay cuando no está configurado/activo
    $this->actingAs($buyer)
        ->post(route('tienda.checkout', $profile->slug), [
            'public_profile_id' => $profile->id,
            'nombre_cliente' => 'Comprador Web',
            'metodo_pago' => 'webpay',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertSessionHasErrors('metodo_pago');

    // Checkout web acepta binance_pay y muestra los detalles en confirmación
    $checkout = $this->actingAs($buyer)
        ->post(route('tienda.checkout', $profile->slug), [
            'public_profile_id' => $profile->id,
            'nombre_cliente' => 'Comprador Web',
            'metodo_pago' => 'binance_pay',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);

    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->latest('id')->first();
    expect($pedido->metodo_pago)->toBe('binance_pay');
    $checkout->assertRedirect(route('tienda.confirmacion', [
        'slug' => $profile->slug,
        'pedidoId' => $pedido->id,
    ]));
});

test('el vendedor ve los productos de un pedido creado con el checkout web', function () {
    [$owner, $profile, , $producto] = setupStoreForPaymentTests();

    $owner->givePermissionTo(
        Permission::firstOrCreate(['name' => 'comercial.oportunidades.viewAny']),
    );

    $buyer = User::factory()->create();

    $this->actingAs($buyer)
        ->post(route('tienda.checkout', $profile->slug), [
            'public_profile_id' => $profile->id,
            'nombre_cliente' => 'Comprador Web',
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 2]],
        ])
        ->assertRedirect();

    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)->latest('id')->firstOrFail();

    expect($pedido->items()->count())->toBe(1)
        ->and($pedido->items()->sole()->nombre_producto)->toBe($producto->nombre)
        ->and($pedido->items()->sole()->owner_id)->toBe($owner->getOwnerId());

    // El comprador sigue viendo el resumen de su pedido.
    $this->actingAs($buyer)
        ->get(route('tienda.confirmacion', [
            'slug' => $profile->slug,
            'pedidoId' => $pedido->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/Confirmacion')
            ->has('pedido.items', 1));

    // El vendedor ve los productos solicitados en el detalle del pedido.
    $this->actingAs($owner)
        ->get(route('pedidos-recibidos.show', $pedido))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/PedidosRecibidos/Show')
            ->has('pedido.items', 1)
            ->where('pedido.items.0.nombre_producto', $producto->nombre));
});
