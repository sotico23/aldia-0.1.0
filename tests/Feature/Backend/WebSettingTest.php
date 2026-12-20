<?php

use App\Models\User;
use App\Models\WebSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'admin.web-settings.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.web-settings.edit', 'guard_name' => 'web']);

    $this->user = User::factory()->create();
    $this->user->givePermissionTo('admin.web-settings.viewAny');
});

test('master can set and remove the global WhatsApp contact', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->user->givePermissionTo('admin.web-settings.edit');
    $settings = WebSetting::factory()->create();
    $payload = [
        'app_name' => 'Redcliente',
        'app_title' => 'Redcliente',
        'timezone' => 'UTC',
        'locale' => 'es_CL',
        'currency' => 'CLP',
        'currency_symbol' => '$',
    ];
    $updateUrl = route('configuracion-web.update', $settings);
    $contactUrl = 'https://wa.me/56912345678';

    $this->actingAs($this->user)->putJson($updateUrl, [
        ...$payload,
        'whatsapp_contact_url' => 'https://wa.me.example.com/56912345678',
    ])->assertJsonValidationErrors('whatsapp_contact_url');

    $this->get(route('contacto'))->assertInertia(
        fn (Assert $page) => $page->where('whatsapp_contact_url', null),
    );

    $this->putJson($updateUrl, [
        ...$payload,
        'whatsapp_contact_url' => $contactUrl,
    ])->assertRedirect(route('configuracion-web.index'));

    expect($settings->refresh()->whatsapp_contact_url)->toBe($contactUrl);
    $this->get(route('contacto'))->assertInertia(
        fn (Assert $page) => $page->where('whatsapp_contact_url', $contactUrl),
    );

    $this->putJson($updateUrl, [
        ...$payload,
        'whatsapp_contact_url' => '',
    ])->assertRedirect(route('configuracion-web.index'));

    $this->get(route('contacto'))->assertInertia(
        fn (Assert $page) => $page->where('whatsapp_contact_url', null),
    );
});

test('a web settings editor without Master cannot change the WhatsApp contact', function () {
    $this->user->givePermissionTo('admin.web-settings.edit');
    $settings = WebSetting::factory()->create([
        'whatsapp_contact_url' => 'https://wa.me/56912345678',
    ]);

    $this->actingAs($this->user)->putJson(route('configuracion-web.update', $settings), [
        'whatsapp_contact_url' => null,
    ])->assertForbidden();
    $this->patchJson(route('configuracion-web.whatsapp-contact.update'), [
        'whatsapp_contact_url' => null,
    ])->assertForbidden();

    expect($settings->refresh()->whatsapp_contact_url)->toBe('https://wa.me/56912345678');
});

test('master saves WhatsApp independently of the other web settings', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $settings = WebSetting::factory()->create(['app_name' => 'Nombre guardado']);
    $url = route('configuracion-web.whatsapp-contact.update');

    $this->actingAs($this->user)->patchJson($url, [
        'whatsapp_contact_url' => 'https://example.test/56912345678',
    ])->assertJsonValidationErrors('whatsapp_contact_url');

    $this->from(route('configuracion-web.index'))->patchJson($url, [
        'whatsapp_contact_url' => 'https://wa.me/56912345678',
        'app_name' => 'Nombre ignorado',
    ])->assertRedirect(route('configuracion-web.index'));

    expect($settings->refresh()->whatsapp_contact_url)->toBe('https://wa.me/56912345678')
        ->and($settings->app_name)->toBe('Nombre guardado');

    $this->get(route('contacto'))->assertInertia(
        fn (Assert $page) => $page->where('whatsapp_contact_url', 'https://wa.me/56912345678'),
    );

    $this->patchJson($url, ['whatsapp_contact_url' => ''])->assertRedirect();
    expect($settings->refresh()->whatsapp_contact_url)->toBeNull();
});

test('telegram-login-credentials can be saved with valid values', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->user->givePermissionTo('admin.web-settings.edit');

    $settings = WebSetting::factory()->create();

    $response = $this->actingAs($this->user)->putJson(route('configuracion-web.update', $settings->id), [
        'app_name' => 'GrowERP',
        'app_title' => 'GrowERP - Tu ERP todo-en-uno',
        'timezone' => 'UTC',
        'locale' => 'es_CL',
        'currency' => 'CLP',
        'currency_symbol' => '$',
        'telegram_login_bot_name' => 'mi_plataforma_bot',
        'telegram_login_bot_token' => '123456789:AAExampleToken',
        'telegram_login_redirect_uri' => 'https://example.test/auth/telegram/callback',
    ]);

    $response->assertRedirect(route('configuracion-web.index'));

    $settings->refresh();

    expect($settings->telegram_login_bot_name)->toBe('mi_plataforma_bot');
    expect($settings->telegram_login_bot_token)->toBe('123456789:AAExampleToken');
    expect($settings->telegram_login_redirect_uri)->toBe('https://example.test/auth/telegram/callback');
});

test('telegram-login-username is sanitized removing the leading @', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->user->givePermissionTo('admin.web-settings.edit');

    $settings = WebSetting::factory()->create();

    $response = $this->actingAs($this->user)->putJson(route('configuracion-web.update', $settings->id), [
        'app_name' => 'GrowERP',
        'app_title' => 'GrowERP - Tu ERP todo-en-uno',
        'timezone' => 'UTC',
        'locale' => 'es_CL',
        'currency' => 'CLP',
        'currency_symbol' => '$',
        'telegram_login_bot_name' => '@my_platform_bot',
        'telegram_login_bot_token' => '123456789:AAExampleToken',
        'telegram_login_redirect_uri' => 'https://example.test/auth/telegram/callback',
    ]);

    $response->assertRedirect(route('configuracion-web.index'));

    expect($settings->refresh()->telegram_login_bot_name)->toBe('my_platform_bot');
});

test('telegram-login-credentials require the three fields together', function () {
    $this->user->givePermissionTo('admin.web-settings.edit');

    $settings = WebSetting::factory()->create();

    $response = $this->actingAs($this->user)->putJson(route('configuracion-web.update', $settings->id), [
        'app_name' => 'GrowERP',
        'app_title' => 'GrowERP - Tu ERP todo-en-uno',
        'timezone' => 'UTC',
        'locale' => 'es_CL',
        'currency' => 'CLP',
        'currency_symbol' => '$',
        'telegram_login_bot_name' => 'my_platform_bot',
        'telegram_login_redirect_uri' => 'https://example.test/auth/telegram/callback',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('telegram_login_bot_token');
});

test('telegram-login empty fields are not persisted', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->user->givePermissionTo('admin.web-settings.edit');

    $settings = WebSetting::factory()->create([
        'telegram_login_bot_name' => 'old_bot',
        'telegram_login_bot_token' => 'old_token',
        'telegram_login_redirect_uri' => 'https://old.example.test/callback',
    ]);

    $response = $this->actingAs($this->user)->putJson(route('configuracion-web.update', $settings->id), [
        'app_name' => 'GrowERP',
        'app_title' => 'GrowERP - Tu ERP todo-en-uno',
        'timezone' => 'UTC',
        'locale' => 'es_CL',
        'currency' => 'CLP',
        'currency_symbol' => '$',
        'telegram_login_bot_name' => '',
        'telegram_login_bot_token' => '',
        'telegram_login_redirect_uri' => '',
    ]);

    $response->assertRedirect(route('configuracion-web.index'));

    $settings->refresh();

    expect($settings->telegram_login_bot_name)->toBeNull();
    expect($settings->telegram_login_bot_token)->toBeNull();
    expect($settings->telegram_login_redirect_uri)->toBeNull();
});

test('telegram-login credentials can be disconnected', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->user->givePermissionTo('admin.web-settings.edit');

    $settings = WebSetting::factory()->create([
        'telegram_login_bot_name' => 'my_platform_bot',
        'telegram_login_bot_token' => '123456789:AAExampleToken',
        'telegram_login_redirect_uri' => 'https://example.test/auth/telegram/callback',
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.disconnect'));

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
    ]);

    $settings->refresh();

    expect($settings->telegram_login_bot_name)->toBeNull();
    expect($settings->telegram_login_bot_token)->toBeNull();
    expect($settings->telegram_login_redirect_uri)->toBeNull();
});

test('disconnect-telegram-login requires the edit permission', function () {
    // The first user created in a fresh database becomes Super Admin and
    // bypasses permission checks, so use a dedicated second user here.
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('admin.web-settings.viewAny');

    WebSetting::factory()->create();

    $response = $this->actingAs($viewer)->postJson(route('web-settings.telegram-login.disconnect'));

    $response->assertStatus(403);
});

test('telegram-login test requires a bot token', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), []);

    $response->assertStatus(422);
});

test('telegram-login test returns 422 when the token is invalid', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake([
        'api.telegram.org*' => Http::response(['ok' => false], 401),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'invalid_token',
        'bot_username' => 'test_bot',
    ]);

    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
        'message' => 'El Token de Telegram ingresado no es válido o expiró.',
    ]);
});

test('telegram-login test returns 422 when is_bot is false', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake([
        'api.telegram.org*' => Http::response([
            'ok' => true,
            'result' => [
                'is_bot' => false,
                'username' => 'test_bot',
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'valid_token',
        'bot_username' => 'test_bot',
    ]);

    $response->assertStatus(422);
});

test('telegram-login test returns 422 when the bot username does not match', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake([
        'api.telegram.org*' => Http::response([
            'ok' => true,
            'result' => [
                'is_bot' => true,
                'username' => 'different_bot',
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'valid_token',
        'bot_username' => 'test_bot',
    ]);

    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
        'message' => 'El username del bot no coincide con el token proporcionado.',
    ]);
});

test('telegram-login test returns 200 with a valid token', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake([
        'api.telegram.org*' => Http::response([
            'ok' => true,
            'result' => [
                'is_bot' => true,
                'username' => 'test_bot',
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'valid_token',
        'bot_username' => 'test_bot',
    ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'bot_username' => 'test_bot',
    ]);
});

test('telegram-login test handles a username with @ prefix', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake([
        'api.telegram.org*' => Http::response([
            'ok' => true,
            'result' => [
                'is_bot' => true,
                'username' => 'test_bot',
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'valid_token',
        'bot_username' => '@test_bot',
    ]);

    $response->assertStatus(200);
});

test('telegram-login test returns network message on ConnectionException', function () {
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    Http::fake(function () {
        throw new ConnectionException('cURL error 6: Could not resolve host');
    });

    $response = $this->actingAs($this->user)->postJson(route('web-settings.telegram-login.test'), [
        'bot_token' => 'valid_token',
        'bot_username' => 'test_bot',
    ]);

    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
        'message' => 'No se pudo conectar con la API de Telegram. Verifica tu conexión e inténtalo nuevamente.',
    ]);
});

test('login y apk allows Master to manage Telegram without modifying the operations webhook', function () {
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/bot222:staging/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => '']]),
        'api.telegram.org/bot222:staging/getMe' => Http::response([
            'ok' => true, 'result' => ['id' => 222, 'is_bot' => true, 'username' => 'login_staging'],
        ]),
    ]);
    config(['services.telegram.bot_token' => '111:official']);
    $this->user->assignRole(Role::findOrCreate('Master', 'web'));
    $this->actingAs($this->user);
    $payload = ['bot_name' => '@login_staging', 'bot_token' => '222:staging', 'redirect_uri' => 'https://example.test/auth/telegram/callback'];

    $this->putJson(route('configuracion-web.shop-auth.telegram.update'), [
        ...$payload, 'bot_token' => '111:rotated',
    ])->assertUnprocessable()->assertJsonValidationErrors('bot_token');
    $this->put(route('configuracion-web.shop-auth.telegram.update'), $payload)->assertRedirect();
    $this->get(route('configuracion-web.shop-auth.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Backend/ConfiguracionWeb/ShopAuth')
        ->where('telegramLogin.has_token', true)
        ->where('telegramLogin.bot_name', 'login_staging')
        ->missing('telegramLogin.bot_token'));
    $this->postJson(route('configuracion-web.shop-auth.telegram.test'), ['bot_username' => 'login_staging'])
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('webhook_status', 'missing');
    $this->postJson(route('configuracion-web.shop-auth.telegram.disconnect'))->assertOk();
    expect(WebSetting::getSettings()->telegram_login_bot_token)->toBeNull();
    Http::assertSentCount(2);
});
