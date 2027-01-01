<?php

use App\Models\ChannelCredential;
use App\Models\ChannelLink;
use App\Models\User;
use App\Models\WebSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guest cannot access canales page', function () {
    $response = $this->get(route('channel-credentials.index'));

    $response->assertRedirect(route('login'));
});

test('index returns inertia page with credentials and automation', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => 'test:token',
        'telegram_bot_username' => 'test_bot',
        'whatsapp_phone_number_id' => '123456',
        'whatsapp_access_token' => 'test_token',
        'whatsapp_business_id' => 'bus_123',
        'whatsapp_api_version' => 'v22.0',
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->component('Backend/ChannelCredentials')
        ->has('credentials')
        ->where('credentials.telegram_bot_username', 'test_bot')
        ->where('has_credentials', true)
    );
});

test('index does not expose tokens in response', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => 'secret_token_123',
        'whatsapp_access_token' => 'secret_whatsapp_456',
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials.telegram_bot_token', '••••••••••••••••')
        ->where('credentials.whatsapp_access_token', '••••••••••••••••')
    );
});

test('index derives telegram link state from active channel_links even without credentials', function () {
    $linkedAt = now()->subMinutes(5);

    ChannelLink::create([
        'owner_id' => $this->user->getOwnerId(),
        'channel' => 'telegram',
        'bot_scope' => 'global',
        'external_id' => '5301396120',
        'linked_by_user_id' => $this->user->id,
        'linked_at' => $linkedAt,
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->where('credentials.telegram_chat_id', '5301396120')
        ->where('credentials.telegram_linked_at', $linkedAt->toIso8601String())
        ->where('credentials.bot_scope', 'global')
        ->where('credentials.linked_by_user_id', $this->user->id)
        ->where('telegram_link.chat_id', '5301396120')
        ->where('telegram_link.bot_scope', 'global')
        ->where('telegram_link.linked_by_user_id', $this->user->id)
        ->where('telegram_link.source', 'channel_links')
        ->where('has_credentials', false)
    );
});

test('index prefers active channel_link over stale credentials', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_chat_id' => '111111111',
        'telegram_linked_at' => now()->subDay(),
    ]);

    ChannelLink::create([
        'owner_id' => $this->user->getOwnerId(),
        'channel' => 'telegram',
        'bot_scope' => 'global',
        'external_id' => '5301396120',
        'linked_by_user_id' => $this->user->id,
        'linked_at' => now(),
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials.telegram_chat_id', '5301396120')
        ->where('telegram_link.chat_id', '5301396120')
        ->where('telegram_link.source', 'channel_links')
    );
});

test('index ignores revoked telegram links and falls back to credentials', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_chat_id' => '5301396120',
        'telegram_linked_at' => now(),
    ]);

    ChannelLink::create([
        'owner_id' => $this->user->getOwnerId(),
        'channel' => 'telegram',
        'bot_scope' => 'global',
        'external_id' => '999999999',
        'linked_at' => now(),
        'revoked_at' => now(),
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials.telegram_chat_id', '5301396120')
        ->where('telegram_link.chat_id', '5301396120')
        ->where('telegram_link.source', 'channel_credentials')
    );
});

test('index returns unlinked state when only a revoked link exists', function () {
    ChannelLink::create([
        'owner_id' => $this->user->getOwnerId(),
        'channel' => 'telegram',
        'bot_scope' => 'global',
        'external_id' => '5301396120',
        'linked_at' => now(),
        'revoked_at' => now(),
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials', null)
        ->where('telegram_link', null)
        ->where('has_credentials', false)
    );
});

test('index returns has_credentials false when no credentials', function () {
    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertSuccessful();
    $response->assertInertia(fn ($page) => $page
        ->where('has_credentials', false)
        ->where('credentials', null)
    );
});

test('update stores new credentials', function () {
    $response = $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'telegram_bot_token' => 'new_telegram_token',
        'telegram_bot_username' => 'new_bot',
        'whatsapp_phone_number_id' => '987654',
        'whatsapp_access_token' => 'new_whatsapp_token',
        'whatsapp_business_id' => 'bus_999',
        'whatsapp_api_version' => 'v22.0',
    ]);

    $response->assertRedirect(route('channel-credentials.index'));

    $this->assertDatabaseHas('channel_credentials', [
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_username' => 'new_bot',
        'whatsapp_phone_number_id' => '987654',
        'whatsapp_business_id' => 'bus_999',
        'whatsapp_api_version' => 'v22.0',
    ]);

    $credential = ChannelCredential::where('owner_id', $this->user->getOwnerId())->first();
    expect($credential->telegram_bot_token)->toBe('new_telegram_token');
    expect($credential->whatsapp_access_token)->toBe('new_whatsapp_token');
});

test('update ignores masked token placeholders', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => 'existing_token',
        'whatsapp_access_token' => 'whatsapp_existing',
    ]);

    $response = $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'telegram_bot_token' => '••••••••••••••••',
        'whatsapp_access_token' => '••••••••••••••••',
    ]);

    $response->assertRedirect(route('channel-credentials.index'));

    $credential = ChannelCredential::where('owner_id', $this->user->getOwnerId())->first();
    expect($credential->telegram_bot_token)->toBe('existing_token');
    expect($credential->whatsapp_access_token)->toBe('whatsapp_existing');
});

test('update validates required fields types', function () {
    $response = $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'telegram_bot_token' => str_repeat('a', 300),
    ], ['Accept' => 'application/json']);

    $response->assertStatus(422);
});

test('test-telegram returns error when no token configured', function () {
    $response = $this->actingAs($this->user)->post(route('channel-credentials.test-telegram'), [], [
        'Accept' => 'application/json',
    ]);

    $response->assertJson([
        'success' => false,
        'message' => 'No hay token de bot configurado.',
    ]);
});

test('probar telegram consulta el token y webhook sin modificar el destino', function () {
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/bot*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 123, 'username' => 'test_bot']]),
        'api.telegram.org/bot*/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => 'https://n8n.example.test/webhook/live']]),
    ]);

    $this->actingAs($this->user)->postJson(route('channel-credentials.test-telegram'), [
        'telegram_bot_token' => '123:staging',
    ])->assertOk()
        ->assertJsonPath('token_valid', true)
        ->assertJsonPath('webhook_status', 'different');

    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
});

test('el bot personalizado usa un webhook firmado y protege un destino ya ocupado', function (string $current, bool $reject) {
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/bot*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 123, 'username' => 'test_bot']]),
        'api.telegram.org/bot*/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => $current]]),
        'api.telegram.org/bot*/setWebhook' => Http::response(['ok' => ! $reject], $reject ? 400 : 200),
    ]);

    $credential = ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => '123:staging',
        'telegram_mode' => 'custom',
        'bot_type' => 'custom',
    ]);

    $response = $this->actingAs($this->user)->postJson(route('channel-credentials.telegram.webhook'));
    $credential->refresh();

    if ($current !== '') {
        $response->assertUnprocessable()->assertJsonPath('webhook_status', 'different');
        Http::assertSentCount(2);
    } else {
        $response->assertStatus($reject ? 422 : 200)
            ->assertJsonPath('token_valid', true)
            ->assertJsonPath('webhook_status', $reject ? 'failed' : 'registered');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/setWebhook')
            && $request['url'] === route('webhooks.telegram.tenant', ['key' => $credential->telegram_webhook_key])
            && $request['secret_token'] === $credential->telegram_webhook_secret);
    }
})->with([
    'destino ocupado' => ['https://n8n.example.test/webhook/live', false],
    'registro exitoso' => ['', false],
    'Telegram rechaza' => ['', true],
]);

test('canales protege el bot oficial, el de login y el bot de otra tienda', function () {
    Http::preventStrayRequests();
    config(['services.telegram.bot_token' => '123:official', 'services.telegram.client_secret' => '456:login']);
    ChannelCredential::create([
        'owner_id' => User::factory()->create()->id,
        'telegram_bot_token' => '789:other',
    ]);

    $this->actingAs($this->user);
    foreach (['123:rotated', '456:rotated', '789:rotated'] as $token) {
        $this->putJson(route('channel-credentials.update'), [
            'bot_type' => 'custom',
            'telegram_bot_token' => $token,
        ])->assertUnprocessable()->assertJsonValidationErrors('telegram_bot_token');
    }

    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => '999:personal',
        'telegram_mode' => 'global',
        'bot_type' => 'global',
    ]);
    $this->postJson(route('channel-credentials.telegram.webhook'))->assertUnprocessable();

    Http::assertNothingSent();
});

test('cambiar de bot invalida la URL anterior sin registrar un webhook', function () {
    Http::preventStrayRequests();
    $credential = ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => '123:old',
        'telegram_webhook_key' => 'old-key',
        'telegram_webhook_secret' => 'old-secret',
    ]);

    $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'telegram_bot_token' => '456:new',
    ])->assertRedirect();

    expect($credential->fresh()->telegram_webhook_key)->toBeNull()
        ->and($credential->fresh()->telegram_webhook_secret)->toBeNull();
    Http::assertNothingSent();
});

test('test-whatsapp returns error when no credentials configured', function () {
    $response = $this->actingAs($this->user)->post(route('channel-credentials.test-whatsapp'), [], [
        'Accept' => 'application/json',
    ]);

    $response->assertJson([
        'success' => false,
        'message' => 'Credenciales de WhatsApp no configuradas.',
    ]);
});

test('index returns global_telegram_bot_username and app_name props', function () {
    WebSetting::create([
        'app_name' => 'Aldia',
        'global_telegram_bot_username' => 'aldia_global_bot',
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('global_telegram_bot_username', 'aldia_global_bot')
        ->where('app_name', 'Aldia')
    );
});

test('index returns bot_type in credentials', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => 'test:token',
        'telegram_bot_username' => 'test_bot',
        'bot_type' => 'global',
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials.bot_type', 'global')
    );
});

test('update stores bot_type field', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'telegram_bot_token' => 'existing_token',
        'telegram_bot_username' => 'existing_bot',
    ]);

    $response = $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'telegram_bot_token' => 'new_token',
        'bot_type' => 'global',
    ]);

    $response->assertRedirect(route('channel-credentials.index'));

    $this->assertDatabaseHas('channel_credentials', [
        'owner_id' => $this->user->getOwnerId(),
        'bot_type' => 'global',
    ]);
});

test('update persists whatsapp mode and index exposes it', function () {
    $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'whatsapp_mode' => 'global',
    ])->assertRedirect(route('channel-credentials.index'));

    $this->assertDatabaseHas('channel_credentials', [
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_mode' => 'global',
    ]);

    $this->actingAs($this->user)->put(route('channel-credentials.update'), [
        'whatsapp_mode' => 'custom',
        'whatsapp_phone_number_id' => '1234567890',
        'whatsapp_access_token' => 'custom-token',
    ])->assertRedirect(route('channel-credentials.index'));

    $this->assertDatabaseHas('channel_credentials', [
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_mode' => 'custom',
        'whatsapp_phone_number_id' => '1234567890',
    ]);

    $response = $this->actingAs($this->user)->get(route('channel-credentials.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('credentials.whatsapp_mode', 'custom')
        ->where('credentials.whatsapp_access_token', '••••••••••••••••')
    );
});

test('update rejects an invalid whatsapp mode', function () {
    $this->actingAs($this->user)
        ->putJson(route('channel-credentials.update'), [
            'whatsapp_mode' => 'invalid',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('whatsapp_mode');
});

test('test-telemark and test-whatsapp rate limited', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->user)->post(route('channel-credentials.test-telegram'), [], [
            'Accept' => 'application/json',
        ]);
    }

    $response = $this->actingAs($this->user)->post(route('channel-credentials.test-telegram'), [], [
        'Accept' => 'application/json',
    ]);

    $response->assertStatus(429);
});
