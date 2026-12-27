<?php

use App\Events\ChannelConfigurationUpdated;
use App\Listeners\SendChannelConfigurationToN8n;
use App\Models\ChannelCredential;
use App\Models\SystemIntegration;
use App\Models\User;
use App\Services\N8nService;
use App\Support\SafeWebhookUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function grantPhaseOnePermission(User $user, string $name): void
{
    $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    $user->givePermissionTo($permission);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

test('users with only view permission cannot write channel or integration settings', function () {
    $admin = User::factory()->create();
    $viewer = User::factory()->create();
    $viewer->assignRole('Usuario');
    grantPhaseOnePermission($viewer, 'sistema.automatizaciones.viewAny');
    grantPhaseOnePermission($viewer, 'sistema.integraciones.viewAny');

    $this->actingAs($viewer)->put('/canales', [])->assertForbidden();
    $this->actingAs($viewer)->post('/canales/test-telegram')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/test-whatsapp')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/send-test-message')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/automation', [])->assertForbidden();
    $this->actingAs($viewer)->put('/canales/n8n-config', [])->assertForbidden();
    $this->actingAs($viewer)->post('/canales/n8n-config/test')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/telegram/generate-link')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/telegram/unlink')->assertForbidden();
    $this->actingAs($viewer)->post('/canales/telegram/disconnect-bot')->assertForbidden();
    $this->actingAs($viewer)->post('/integraciones-api/save', [])->assertForbidden();
    $this->actingAs($viewer)->post('/integraciones-api/test/webpay')->assertForbidden();

    expect($admin)->not->toBeNull();
});

test('users with only view permission cannot import MRP data or toggle user flags', function () {
    User::factory()->create();
    $viewer = User::factory()->create();
    $viewer->assignRole('Usuario');
    grantPhaseOnePermission($viewer, 'mrp.boms.viewAny');
    grantPhaseOnePermission($viewer, 'admin.usuarios.viewAny');

    $target = User::factory()->create(['owner_id' => $viewer->id]);

    $this->actingAs($viewer)->post('/boms/import', [])->assertForbidden();
    $this->actingAs($viewer)->post('/boms/import-excel', [])->assertForbidden();
    $this->actingAs($viewer)->post('/usuarios-roles/user/'.$target->id.'/toggle-ban')->assertForbidden();
});

test('sensitive write routes declare a write permission', function () {
    $routes = [
        'channel-credentials.update' => 'sistema.automatizaciones.edit',
        'channel-credentials.test-telegram' => 'sistema.automatizaciones.edit',
        'channel-credentials.telegram.webhook' => 'sistema.automatizaciones.edit',
        'channel-credentials.send-test-message' => 'sistema.automatizaciones.edit',
        'channel-credentials.test-whatsapp' => 'sistema.automatizaciones.edit',
        'channel-credentials.send-whatsapp-test-message' => 'sistema.automatizaciones.edit',
        'automation.store' => 'sistema.automatizaciones.edit',
        'automation.test' => 'sistema.automatizaciones.edit',
        'channel-credentials.n8n-config.update' => 'sistema.automatizaciones.edit',
        'channel-credentials.n8n-config.test' => 'sistema.automatizaciones.edit',
        'telegram.login-callback' => 'sistema.automatizaciones.edit',
        'telegram.generate-link' => 'sistema.automatizaciones.edit',
        'telegram.unlink' => 'sistema.automatizaciones.edit',
        'telegram.disconnect-bot' => 'sistema.automatizaciones.edit',
        'integraciones-api.save' => 'sistema.integraciones.edit',
        'integraciones-api.test' => 'sistema.integraciones.edit',
        'cotizaciones.import' => 'comercial.cotizaciones.import',
        'cotizaciones.import_excel' => 'comercial.cotizaciones.import',
        'ventas.import' => 'ventas.ventas.import',
        'productos.importExcel' => 'comercial.productos.import',
        'boms.import' => 'mrp.boms.import',
        'boms.importExcel' => 'mrp.boms.import',
        'boms.export' => 'mrp.boms.export',
        'boms.exportExcel' => 'mrp.boms.export',
        'ordenes-produccion.import' => 'mrp.produccion.import',
        'ordenes-produccion.importExcel' => 'mrp.produccion.import',
        'ordenes-produccion.export' => 'mrp.produccion.export',
        'ordenes-produccion.exportExcel' => 'mrp.produccion.export',
        'calidad.import' => 'mrp.calidad.import',
        'calidad.importExcel' => 'mrp.calidad.import',
        'calidad.export' => 'mrp.calidad.export',
        'calidad.exportExcel' => 'mrp.calidad.export',
        'planificacion.import' => 'mrp.planificacion.import',
        'planificacion.importExcel' => 'mrp.planificacion.import',
        'planificacion.export' => 'mrp.planificacion.export',
        'planificacion.exportExcel' => 'mrp.planificacion.export',
        'usuarios-roles.user.toggle-ban' => 'admin.usuarios.edit',
        'usuarios-roles.toggle-official' => 'admin.usuarios.edit',
        'usuarios-roles.toggle-status' => 'admin.usuarios.edit',
    ];

    foreach ($routes as $name => $permission) {
        $route = Route::getRoutes()->getByName($name);
        expect($route)->not->toBeNull("Route {$name} is not registered.");

        $middleware = implode('|', $route->gatherMiddleware());
        expect(str_contains($middleware, 'permission:'.$permission))
            ->toBeTrue("Route {$name} lacks permission:{$permission}");
    }
});

test('SafeWebhookUrl only accepts public HTTPS destinations', function () {
    expect(SafeWebhookUrl::isValid('https://example.com/webhook'))->toBeTrue()
        ->and(SafeWebhookUrl::isValid('http://example.com/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://localhost/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://127.0.0.1/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://10.0.0.5/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://169.254.169.254/latest/meta-data'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://metadata.google.internal/computeMetadata'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://user:pass@example.com/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('https://example.com@127.0.0.1/webhook'))->toBeFalse()
        ->and(SafeWebhookUrl::isValid('file:///etc/passwd'))->toBeFalse();
});

test('tenant n8n configuration rejects SSRF destinations', function () {
    $user = User::factory()->create();

    foreach (['http://127.0.0.1/webhook', 'https://169.254.169.254/latest', 'https://metadata.google.internal/x'] as $url) {
        $this->actingAs($user)->putJson('/canales/n8n-config', [
            'n8n_telegram_proxy_webhook_url' => $url,
            'n8n_base_url' => $url,
        ])->assertStatus(422)->assertJsonValidationErrors(['n8n_telegram_proxy_webhook_url', 'n8n_base_url']);
    }

    $this->actingAs($user)->postJson('/canales/n8n-config/test', [
        'n8n_telegram_proxy_webhook_url' => 'http://127.0.0.1/webhook',
    ])->assertStatus(422);
});

test('integration save rejects internal WooCommerce and Shopify endpoints', function () {
    $user = User::factory()->create();
    Http::fake();

    $this->actingAs($user)->postJson('/integraciones-api/save', [
        'provider' => 'woocommerce',
        'credentials' => [
            'store_url' => 'http://127.0.0.1/store',
            'consumer_key' => 'ck_test',
            'consumer_secret' => 'cs_test',
        ],
    ])->assertStatus(422);

    $this->actingAs($user)->postJson('/integraciones-api/save', [
        'provider' => 'shopify',
        'credentials' => [
            'shop_domain' => 'evil.example#x.myshopify.com',
            'access_token' => 'shpat_test',
        ],
    ])->assertStatus(422);

    Http::assertNothingSent();
});

test('tenant n8n connection test only sends tenant credentials and never leaks bot tokens', function () {
    config([
        'services.n8n.token' => 'ENV_SECRET_TOKEN',
        'services.n8n.telegram_proxy_url' => 'https://global-n8n.example.com/webhook/proxy',
    ]);
    config(['services.telegram.bot_token' => 'GLOBAL_BOT_TOKEN']);

    SystemIntegration::create([
        'provider' => 'n8n',
        'telegram_proxy_url' => 'https://global-n8n.example.com/webhook/proxy',
        'api_key' => 'GLOBAL_DB_API_KEY',
        'is_active' => true,
    ]);

    $user = User::factory()->create();

    ChannelCredential::create([
        'owner_id' => $user->getOwnerId(),
        'telegram_bot_token' => 'TENANT_BOT_TOKEN',
        'telegram_bot_username' => 'tenant_bot',
        'n8n_telegram_proxy_webhook_url' => 'https://tenant.example.com/webhook/proxy',
        'n8n_api_key' => 'TENANT_API_KEY',
    ]);

    Http::fake([
        'https://tenant.example.com/*' => Http::response(['status' => 'ok'], 200),
    ]);

    $this->actingAs($user)->postJson('/canales/n8n-config/test')
        ->assertOk()
        ->assertJson(['success' => true]);

    Http::assertSent(function ($request) {
        $body = $request->data();

        return $request->url() === 'https://tenant.example.com/webhook/proxy'
            && $request->header('X-N8N-TOKEN')[0] === 'TENANT_API_KEY'
            && empty($request->header('X-API-Key'))
            && ! array_key_exists('bot_token', $body)
            && ! str_contains($request->body(), 'GLOBAL')
            && ! str_contains($request->body(), 'TENANT_BOT_TOKEN');
    });
});

test('n8n service refuses to call a URL resolving to a private IP', function () {
    Http::fake();

    $result = app(N8nService::class)->testTenantConnection('http://127.0.0.1/webhook');

    expect($result['success'])->toBeFalse();
    Http::assertNothingSent();
});

test('channel configuration listener does not send bot token or call unsafe URLs', function () {
    Http::fake();

    $user = User::factory()->create();

    ChannelCredential::create([
        'owner_id' => $user->getOwnerId(),
        'telegram_bot_token' => 'TENANT_BOT_TOKEN',
        'telegram_bot_username' => 'tenant_bot',
        'n8n_telegram_proxy_webhook_url' => 'http://127.0.0.1/webhook/proxy',
        'bot_type' => 'custom',
    ]);

    (new SendChannelConfigurationToN8n)->handle(
        new ChannelConfigurationUpdated($user->getOwnerId(), $user->id, 'custom')
    );

    Http::assertNothingSent();
});
