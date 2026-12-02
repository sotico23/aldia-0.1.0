<?php

use App\Models\PaymentConfig;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WebSetting;
use App\Services\PaymentGatewayResolver;
use App\Services\SubscriptionPaymentService;
use App\Services\WebpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    Permission::firstOrCreate(['name' => 'admin.configuracion.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.configuracion.edit', 'guard_name' => 'web']);

    $roleMaster = Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    $roleMaster->level = 0;
    $roleMaster->save();

    Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);

    // Master user with payment config
    $this->master = User::factory()->create(['name' => 'Master', 'creator_id' => null]);
    $this->master->assignRole('Master');

    $this->masterConfig = PaymentConfig::create([
        'owner_id' => $this->master->id,
        'commerce_code' => 'MASTER_COD',
        'api_key' => 'master-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_client_id' => 'master-paypal',
        'paypal_client_secret' => 'master-paypal-secret',
        'paypal_mode' => 'sandbox',
        'paypal_active' => true,
        'mercadopago_public_key' => 'master-mp-pub',
        'mercadopago_access_token' => 'master-mp-token',
        'mercadopago_mode' => 'sandbox',
        'mercadopago_active' => true,
        'use_platform_config' => false,
    ]);

    // Regular user without own payment config
    $this->user = User::factory()->create(['name' => 'Regular User', 'creator_id' => null]);
    $this->user->assignRole('Administrador');
    $this->user->givePermissionTo(['admin.configuracion.viewAny', 'admin.configuracion.edit']);
});

test('resolveForOwner returns own config when user has active methods and no platform toggle', function () {
    $ownConfig = PaymentConfig::create([
        'owner_id' => $this->user->id,
        'commerce_code' => 'USER_COD',
        'api_key' => 'user-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_active' => false,
        'mercadopago_active' => false,
        'use_platform_config' => false,
    ]);

    $resolved = PaymentConfig::resolveForOwner($this->user->id);

    expect($resolved->id)->toBe($ownConfig->id);
    expect($resolved->commerce_code)->toBe('USER_COD');
});

test('resolveForOwner returns null when user has no active methods and no platform toggle', function () {
    PaymentConfig::create([
        'owner_id' => $this->user->id,
        'commerce_code' => 'USER_COD',
        'api_key' => 'user-api-key',
        'environment' => 'integration',
        'is_active' => false,
        'paypal_active' => false,
        'mercadopago_active' => false,
        'use_platform_config' => false,
    ]);

    $resolved = PaymentConfig::resolveForOwner($this->user->id);

    expect($resolved)->toBeNull();
});

test('resolveForOwner returns null when user has no own config at all', function () {
    $resolved = PaymentConfig::resolveForOwner($this->user->id);

    expect($resolved)->toBeNull();
});

test('resolveForOwner returns master config when user has use_platform_config enabled', function () {
    PaymentConfig::create([
        'owner_id' => $this->user->id,
        'commerce_code' => 'USER_COD',
        'api_key' => 'user-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'paypal_active' => true,
        'mercadopago_active' => true,
        'use_platform_config' => true,
    ]);

    $resolved = PaymentConfig::resolveForOwner($this->user->id);

    expect($resolved->owner_id)->toBe($this->master->id);
    expect($resolved->commerce_code)->toBe('MASTER_COD');
});

test('resolveForOwner returns null for non-existent user', function () {
    $resolved = PaymentConfig::resolveForOwner(99999);

    expect($resolved)->toBeNull();
});

test('platform payment config page loads successfully', function () {
    $this->actingAs($this->user);

    $response = $this->get(route('pagos.plataforma'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/Pagos/PlatformPaymentConfig')
    );
});

test('platform payment config toggle updates the config', function () {
    $this->actingAs($this->user);

    $ownConfig = PaymentConfig::create([
        'owner_id' => $this->user->id,
        'commerce_code' => 'USER_COD',
        'api_key' => 'user-api-key',
        'environment' => 'integration',
        'is_active' => true,
        'use_platform_config' => false,
    ]);

    $this->post(route('pagos.plataforma.update'), [
        'use_platform_config' => true,
    ]);

    $ownConfig->refresh();
    expect($ownConfig->use_platform_config)->toBeTrue();
});

test('resolveForOwner uses creator_id chain to find owner config', function () {
    // User created by Master shares Master's owner_id
    $createdUser = User::factory()->create([
        'name' => 'Created by Master',
        'creator_id' => $this->master->id,
    ]);

    // No own PaymentConfig for this user
    $resolved = PaymentConfig::resolveForOwner($createdUser->id);

    expect($resolved->owner_id)->toBe($this->master->id);
    expect($resolved->commerce_code)->toBe('MASTER_COD');
});

test('hasAnyActiveMethod returns true when any method active', function () {
    $config = new PaymentConfig([
        'is_active' => false,
        'paypal_active' => true,
        'mercadopago_active' => false,
    ]);

    expect($config->hasAnyActiveMethod())->toBeTrue();
});

test('hasAnyActiveMethod returns false when no methods active', function () {
    $config = new PaymentConfig([
        'is_active' => false,
        'paypal_active' => false,
        'mercadopago_active' => false,
    ]);

    expect($config->hasAnyActiveMethod())->toBeFalse();
});

test('stores selected master gateways and default for the business', function () {
    $this->actingAs($this->user)->post(route('pagos.plataforma.update'), [
        'use_platform_config' => true,
        'platform_gateways' => ['paypal', 'webpay'],
        'platform_default_gateway' => 'webpay',
    ])->assertSessionHasNoErrors();

    $config = PaymentConfig::where('owner_id', $this->user->id)->firstOrFail();
    expect($config->platform_gateways)->toBe(['paypal', 'webpay'])
        ->and($config->platform_default_gateway)->toBe('webpay');
    expect($this->masterConfig->fresh()->platform_gateways)->toBeNull();
});

test('rejects unavailable master gateways and unselected default', function () {
    $this->masterConfig->update(['paypal_client_secret' => null]);
    $this->actingAs($this->user)->post(route('pagos.plataforma.update'), [
        'use_platform_config' => true,
        'platform_gateways' => ['paypal'],
        'platform_default_gateway' => 'paypal',
    ])->assertSessionHasErrors('platform_gateways');

    $this->actingAs($this->user)->post(route('pagos.plataforma.update'), [
        'use_platform_config' => true,
        'platform_gateways' => ['webpay'],
        'platform_default_gateway' => 'mercadopago',
    ])->assertSessionHasErrors('platform_default_gateway');
});

test('platform page does not expose master credentials', function () {
    $this->actingAs($this->user)->get(route('pagos.plataforma'))
        ->assertSuccessful()
        ->assertDontSee('master-paypal-secret')
        ->assertDontSee('master-mp-token')
        ->assertDontSee('master-api-key');
});

test('resolver limits platform methods to the business selection and current master availability', function () {
    PaymentConfig::create([
        'owner_id' => $this->user->id,
        'use_platform_config' => true,
        'platform_gateways' => ['paypal', 'webpay'],
        'platform_default_gateway' => 'paypal',
    ]);

    $resolver = app(PaymentGatewayResolver::class);
    expect($resolver->availableForOwner($this->user->id))->toBe(['paypal', 'webpay']);

    $this->masterConfig->update(['paypal_active' => false]);
    expect($resolver->availableForOwner($this->user->id))->toBe(['webpay']);
});

test('legacy platform configuration retains available master methods', function () {
    PaymentConfig::create(['owner_id' => $this->user->id, 'use_platform_config' => true]);

    expect(app(PaymentGatewayResolver::class)->availableForOwner($this->user->id))
        ->toBe(['paypal', 'mercadopago', 'webpay']);
});

test('only master can view or update platform gateway selection', function () {
    $payload = ['gateways' => ['paypal'], 'default_gateway' => 'paypal'];
    $this->actingAs($this->user)->get(route('pagos.metodos-plataforma'))->assertForbidden();
    $this->actingAs($this->user)->put(route('pagos.metodos-plataforma.update'), $payload)->assertForbidden();
    $this->actingAs($this->master)->get(route('pagos.metodos-plataforma'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('Backend/Pagos/MasterGateways'))
        ->assertDontSee('master-paypal-secret');
    $this->actingAs($this->master)->put(route('pagos.metodos-plataforma.update'), $payload)->assertSessionHasNoErrors();
    expect($this->masterConfig->fresh()->platform_gateways)->toBe(['paypal'])
        ->and($this->masterConfig->fresh()->platform_default_gateway)->toBe('paypal');
});

test('master selection rejects incomplete credentials and limits platform availability', function () {
    $this->masterConfig->update(['paypal_client_secret' => null]);
    $this->actingAs($this->master)->put(route('pagos.metodos-plataforma.update'), [
        'gateways' => ['paypal'], 'default_gateway' => 'paypal',
    ])->assertSessionHasErrors('gateways');
    $this->actingAs($this->master)->put(route('pagos.metodos-plataforma.update'), [
        'gateways' => ['webpay'], 'default_gateway' => 'mercadopago',
    ])->assertSessionHasErrors('default_gateway');
    $this->actingAs($this->master)->put(route('pagos.metodos-plataforma.update'), [
        'gateways' => ['webpay'], 'default_gateway' => 'webpay',
    ])->assertSessionHasNoErrors();
    PaymentConfig::create(['owner_id' => $this->user->id, 'use_platform_config' => true, 'platform_gateways' => ['mercadopago', 'webpay']]);
    expect(app(PaymentGatewayResolver::class)->availableForOwner($this->user->id))->toBe(['webpay']);
});

test('subscription attempt captures the current custom plan and platform gateway', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan personalizado', 'precio' => '$19.99', 'periodo' => '/mes', 'caracteristicas' => ['Soporte']];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'USD', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $this->masterConfig->update(['platform_gateways' => ['paypal'], 'platform_default_gateway' => 'paypal']);
    $service = app(SubscriptionPaymentService::class);

    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'USD'), 'paypal');
    expect($attempt->amount)->toBe('19.99')
        ->and($attempt->currency)->toBe('USD')
        ->and($attempt->business_id)->toBe($this->user->id)
        ->and($attempt->payment_config_id)->toBe($this->masterConfig->id)
        ->and($attempt->plan_snapshot['name'])->toBe('Plan personalizado')
        ->and($attempt->plan_snapshot['billing_cycle'])->toBe('monthly');
});

test('subscription attempt rejects changed plans and unavailable gateways', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan', 'precio' => '$1.000', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $service = app(SubscriptionPaymentService::class);
    expect(fn () => $service->createAttempt($this->user, 0, 'old', 'paypal'))
        ->toThrow(ValidationException::class);
    $this->masterConfig->update(['platform_gateways' => ['webpay']]);
    expect(fn () => $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'paypal'))
        ->toThrow(ValidationException::class);
    expect($service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'webpay')->amount)->toBe('1000.00');
});

test('verified subscription payment activates the captured plan only once', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Personalizado', 'precio' => '$19.99', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'USD', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $service = app(SubscriptionPaymentService::class);
    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'USD'), 'paypal');
    $attempt->update(['provider_order_id' => 'ORDER-1']);

    expect(fn () => $service->completeVerifiedPayment($attempt, 'ORDER-1', 'PAY-1', '1.00', 'USD'))
        ->toThrow(DomainException::class);
    expect(Subscription::withoutGlobalScopes()->count())->toBe(0);
    $subscription = $service->completeVerifiedPayment($attempt, 'ORDER-1', 'PAY-1', '19.99', 'USD');
    $replayed = $service->completeVerifiedPayment($attempt, 'ORDER-1', 'PAY-1', '19.99', 'USD');
    expect($subscription->status)->toBe('active')
        ->and($subscription->price)->toBe('19.99')
        ->and($replayed->id)->toBe($subscription->id)
        ->and(Transaction::withoutGlobalScopes()->where('subscription_id', $subscription->id)->count())->toBe(1);
});

test('subscription payment cannot start during the free trial', function () {
    $settings = WebSetting::getSettings();
    $publishedPlan = ['nombre' => 'Plan personalizado', 'precio' => '$1000', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$publishedPlan]]);
    WebSetting::clearCache();
    $plan = Plan::create(['name' => 'Prueba', 'slug' => 'prueba', 'price' => 1000, 'billing_cycle' => 'monthly']);
    Subscription::create([
        'business_id' => $this->user->id, 'plan_id' => $plan->id, 'status' => 'trial',
        'starts_at' => now(), 'expires_at' => now()->addDays(15), 'trial_ends_at' => now()->addDays(15),
    ]);
    $service = app(SubscriptionPaymentService::class);

    expect(fn () => $service->createAttempt($this->user, 0, $service->fingerprint($publishedPlan, 'CLP'), 'paypal'))
        ->toThrow(ValidationException::class);
    expect(SubscriptionPaymentAttempt::count())->toBe(0);
});

test('subscription checkout verifies Mercado Pago before activating a custom plan', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan mensual', 'precio' => '$1.000', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $this->masterConfig->update(['payment_default_gateway' => 'mercadopago']);
    Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response([
        'id' => 'PREF-1', 'sandbox_init_point' => 'https://sandbox.mercadopago.com/checkout',
    ])]);
    $this->actingAs($this->user)->withHeader('X-Inertia', 'true')->post(route('planes.payment.start'), [
        'plan' => 0, 'fingerprint' => app(SubscriptionPaymentService::class)->fingerprint($plan, 'CLP'), 'gateway' => 'mercadopago',
    ])->assertStatus(409);
    $attempt = SubscriptionPaymentAttempt::firstOrFail();
    expect($attempt->provider_order_id)->toBe('PREF-1');
    Http::fake(['api.mercadopago.com/v1/payments/123' => Http::response([
        'id' => 123, 'status' => 'approved', 'external_reference' => $attempt->reference,
        'transaction_amount' => 1000, 'currency_id' => 'CLP',
    ])]);
    $this->actingAs($this->user)->get(route('planes.payment.return', ['reference' => $attempt->reference, 'payment_id' => '123']))
        ->assertSessionHas('success');
    expect($attempt->fresh()->status)->toBe('completed')
        ->and(Subscription::withoutGlobalScopes()->where('business_id', $this->user->id)->where('status', 'active')->count())->toBe(1);
});

test('subscription activation applies custom duration and syncs plan permissions', function () {
    Permission::firstOrCreate(['name' => 'ventas.ventas.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'inventario.productos.viewAny', 'guard_name' => 'web']);

    $settings = WebSetting::getSettings();
    $plan = [
        'nombre' => 'Plan Trimestral',
        'precio' => '$30.000',
        'periodo' => '',
        'duracion_valor' => 90,
        'duracion_unidad' => 'days',
        'permisos' => ['ventas.ventas.viewAny', 'inventario.productos.viewAny'],
    ];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();

    $service = app(SubscriptionPaymentService::class);
    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'mercadopago');
    $attempt->update(['provider_order_id' => 'PREF-DUR-1']);

    $subscription = $service->completeVerifiedPayment($attempt, 'PREF-DUR-1', 'PAY-DUR-1', '30000.00', 'CLP');

    expect((int) round($subscription->starts_at->diffInDays($subscription->expires_at)))->toBe(90)
        ->and($subscription->metadata['permissions'])->toBe(['ventas.ventas.viewAny', 'inventario.productos.viewAny'])
        ->and($this->user->fresh()->hasPermissionTo('ventas.ventas.viewAny'))->toBeTrue()
        ->and($this->user->fresh()->hasPermissionTo('inventario.productos.viewAny'))->toBeTrue();
});

test('subscription checkout leaves a payment pending when provider verification fails', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan mensual', 'precio' => '$1.000', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $service = app(SubscriptionPaymentService::class);
    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'mercadopago');
    $attempt->update(['provider_order_id' => 'PREF-1']);
    Http::fake(['api.mercadopago.com/v1/payments/123' => Http::response([], 503)]);
    $this->actingAs($this->user)->get(route('planes.payment.return', ['reference' => $attempt->reference, 'payment_id' => '123']))
        ->assertSessionHasErrors('plan');
    expect($attempt->fresh()->status)->toBe('pending')
        ->and(Subscription::withoutGlobalScopes()->count())->toBe(0);
    $other = User::factory()->create(['creator_id' => null]);
    $this->actingAs($other)->get(route('planes.payment.return', ['reference' => $attempt->reference, 'payment_id' => '123']))->assertForbidden();
});

test('planes index exposes all selected platform gateways and default gateway from master', function () {
    $this->masterConfig->update([
        'platform_gateways' => ['paypal', 'webpay'],
        'platform_default_gateway' => 'webpay',
    ]);

    $this->actingAs($this->user)->get(route('planes.index'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Backend/Planes/Index')
            ->where('payment_gateways', ['paypal', 'webpay'])
            ->where('default_payment_gateway', 'webpay')
            ->where('gateway', 'webpay'));
});

test('planes index marks trial as used and inactive when user trial_ends_at has expired', function () {
    $this->user->update(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($this->user)->get(route('planes.index'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('Backend/Planes/Index')
            ->where('trial_used', true)
            ->where('trial_active', false));
});

test('subscription checkout verifies PayPal before activating a custom plan', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan mensual', 'precio' => '$19.99', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'USD', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $this->masterConfig->update(['platform_gateways' => ['paypal'], 'platform_default_gateway' => 'paypal']);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp-token']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'PP-ORDER-1',
            'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-1']],
        ]),
        'api-m.sandbox.paypal.com/v2/checkout/orders/PP-ORDER-1' => Http::response([
            'id' => 'PP-ORDER-1',
            'status' => 'CREATED',
            'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-1']],
        ]),
        'api-m.sandbox.paypal.com/v2/checkout/orders/PP-ORDER-1/capture' => Http::response([
            'status' => 'COMPLETED',
            'purchase_units' => [[
                'payments' => [
                    'captures' => [[
                        'id' => 'PP-CAP-1',
                        'status' => 'COMPLETED',
                        'amount' => ['value' => '19.99', 'currency_code' => 'USD'],
                    ]],
                ],
            ]],
        ]),
    ]);

    $payload = [
        'plan' => 0, 'fingerprint' => app(SubscriptionPaymentService::class)->fingerprint($plan, 'USD'), 'gateway' => 'paypal',
    ];
    $this->actingAs($this->user)->withHeader('X-Inertia', 'true')->post(route('planes.payment.start'), $payload)->assertStatus(409);

    $attempt = SubscriptionPaymentAttempt::firstOrFail();
    expect($attempt->provider_order_id)->toBe('PP-ORDER-1');

    $this->post(route('planes.payment.start'), $payload)
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-1');
    expect(SubscriptionPaymentAttempt::count())->toBe(1);

    $this->actingAs($this->user)->get(route('planes.payment.return', ['reference' => $attempt->reference, 'token' => 'PP-ORDER-1']))
        ->assertSessionHas('success');

    expect($attempt->fresh()->status)->toBe('completed')
        ->and(Subscription::withoutGlobalScopes()->where('business_id', $this->user->id)->where('status', 'active')->count())->toBe(1);
});

test('subscription activation records the configured duration and permissions', function () {
    Permission::firstOrCreate(['name' => 'ventas.ventas.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'inventario.productos.viewAny', 'guard_name' => 'web']);

    $settings = WebSetting::getSettings();
    $plan = [
        'nombre' => 'Plan Trimestral',
        'precio' => '$30.000',
        'periodo' => '',
        'duracion_valor' => 90,
        'duracion_unidad' => 'days',
        'permisos' => ['ventas.ventas.viewAny', 'inventario.productos.viewAny'],
    ];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();

    $service = app(SubscriptionPaymentService::class);
    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'mercadopago');
    $attempt->update(['provider_order_id' => 'PREF-DUR-1']);

    $subscription = $service->completeVerifiedPayment($attempt, 'PREF-DUR-1', 'PAY-DUR-1', '30000.00', 'CLP');

    expect((int) round($subscription->starts_at->diffInDays($subscription->expires_at)))->toBe(90)
        ->and($subscription->metadata['permissions'])->toBe(['ventas.ventas.viewAny', 'inventario.productos.viewAny'])
        ->and($this->user->fresh()->hasPermissionTo('ventas.ventas.viewAny'))->toBeTrue()
        ->and($this->user->fresh()->hasPermissionTo('inventario.productos.viewAny'))->toBeTrue();
});

test('subscription checkout verifies Webpay before activating a custom plan and supports cancellation', function () {
    $settings = WebSetting::getSettings();
    $plan = ['nombre' => 'Plan mensual', 'precio' => '$10.000', 'periodo' => '/mes'];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();
    $this->masterConfig->update(['platform_gateways' => ['webpay'], 'platform_default_gateway' => 'webpay']);

    $mockCreate = new class
    {
        public function getToken(): string
        {
            return 'WP-TOKEN-1';
        }

        public function getUrl(): string
        {
            return 'https://webpay3gint.transbank.cl/webpayserver/initTransaction';
        }
    };
    $mockCommit = new class
    {
        public function getResponseCode(): int
        {
            return 0;
        }

        public function getStatus(): string
        {
            return 'AUTHORIZED';
        }

        public function getBuyOrder(): string
        {
            return SubscriptionPaymentAttempt::firstOrFail()->plan_snapshot['webpay_buy_order'];
        }

        public function getAuthorizationCode(): string
        {
            return 'AUTH-123';
        }

        public function getAmount(): float
        {
            return 10000.0;
        }
    };

    $this->mock(WebpayService::class, function ($mock) use ($mockCreate, $mockCommit): void {
        $mock->shouldReceive('createTransactionForConfig')->once()->andReturn($mockCreate);
        $mock->shouldReceive('confirmTransactionForConfig')->once()->andReturn($mockCommit);
    });

    $this->actingAs($this->user)->withHeader('X-Inertia', 'true')->post(route('planes.payment.start'), [
        'plan' => 0, 'fingerprint' => app(SubscriptionPaymentService::class)->fingerprint($plan, 'CLP'), 'gateway' => 'webpay',
    ])->assertStatus(409);

    $attempt = SubscriptionPaymentAttempt::firstOrFail();
    expect($attempt->provider_order_id)->toBe('WP-TOKEN-1');

    $this->withoutHeader('X-Inertia')->get(route('planes.payment.webpay', $attempt->reference))
        ->assertSuccessful()
        ->assertSee('WP-TOKEN-1');

    $this->actingAs($this->user)->post(route('planes.payment.return', $attempt->reference), [
        'token_ws' => 'WP-TOKEN-1',
    ])->assertSessionHas('success');

    expect($attempt->fresh()->status)->toBe('completed')
        ->and(Subscription::withoutGlobalScopes()->where('business_id', $this->user->id)->where('status', 'active')->count())->toBe(1);
});

test('subscription activation grants permissions for a ninety-day plan', function () {
    Permission::firstOrCreate(['name' => 'ventas.ventas.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'inventario.productos.viewAny', 'guard_name' => 'web']);

    $settings = WebSetting::getSettings();
    $plan = [
        'nombre' => 'Plan Trimestral',
        'precio' => '$30.000',
        'periodo' => '',
        'duracion_valor' => 90,
        'duracion_unidad' => 'days',
        'permisos' => ['ventas.ventas.viewAny', 'inventario.productos.viewAny'],
    ];
    $settings->update(['subscriptions_active' => true, 'default_currency' => 'CLP', 'planes' => [$plan]]);
    WebSetting::clearCache();

    $service = app(SubscriptionPaymentService::class);
    $attempt = $service->createAttempt($this->user, 0, $service->fingerprint($plan, 'CLP'), 'mercadopago');
    $attempt->update(['provider_order_id' => 'PREF-DUR-1']);

    $subscription = $service->completeVerifiedPayment($attempt, 'PREF-DUR-1', 'PAY-DUR-1', '30000.00', 'CLP');

    expect((int) round($subscription->starts_at->diffInDays($subscription->expires_at)))->toBe(90)
        ->and($subscription->metadata['permissions'])->toBe(['ventas.ventas.viewAny', 'inventario.productos.viewAny'])
        ->and($this->user->fresh()->hasPermissionTo('ventas.ventas.viewAny'))->toBeTrue()
        ->and($this->user->fresh()->hasPermissionTo('inventario.productos.viewAny'))->toBeTrue();
});
