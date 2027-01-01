<?php

use App\Models\ChannelCredential;
use App\Models\SystemIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('send-whatsapp-test-message returns error when no phone_number_id saved', function () {
    $response = $this->actingAs($this->user)->postJson(route('channel-credentials.send-whatsapp-test-message'));

    $response->assertJson([
        'success' => false,
        'message' => 'No hay un Phone Number ID de WhatsApp configurado.',
    ]);
});

test('send-whatsapp-test-message returns error when no destination number provided', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_access_token' => 'test_token',
        'whatsapp_phone_number_id' => '1234567890',
    ]);

    Http::fake([
        'graph.facebook.com*' => Http::response(['ok' => true], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(route('channel-credentials.send-whatsapp-test-message'));

    $response->assertJson([
        'success' => false,
        'message' => 'Debes proporcionar un número de WhatsApp destino.',
    ]);
});

test('send-whatsapp-test-message sends message successfully', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_access_token' => 'test_token',
        'whatsapp_phone_number_id' => '1234567890',
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/1234567890/messages' => Http::response([
            'messages' => [['id' => 'wamid.test123']],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(
        route('channel-credentials.send-whatsapp-test-message'),
        ['whatsapp_to' => '+34600123456']
    );

    $response->assertJson(['success' => true]);
});

test('send-whatsapp-test-message uses stored credentials when no phoneNumberId in body', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_access_token' => 'test_token',
        'whatsapp_phone_number_id' => '9876543210',
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/9876543210/messages' => Http::response([
            'messages' => [['id' => 'wamid.stored456']],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(
        route('channel-credentials.send-whatsapp-test-message'),
        ['whatsapp_to' => '+34600987654']
    );

    $response->assertJson(['success' => true]);
});

test('test-whatsapp returns error when no credentials configured', function () {
    $response = $this->actingAs($this->user)->postJson(route('channel-credentials.test-whatsapp'));

    $response->assertJson([
        'success' => false,
        'message' => 'Credenciales de WhatsApp no configuradas.',
    ]);
});

test('test-whatsapp uses the official global credentials in global mode', function () {
    SystemIntegration::create([
        'provider' => 'whatsapp',
        'whatsapp_phone_number_id' => '111222333',
        'whatsapp_access_token' => 'global-token',
        'whatsapp_api_version' => 'v22.0',
        'is_active' => true,
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/111222333' => Http::response([
            'id' => '111222333',
            'display_phone' => '+56912345678',
            'business' => ['id' => 'biz-global'],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(
        route('channel-credentials.test-whatsapp'),
        ['mode' => 'global']
    );

    $response->assertOk()->assertJson([
        'success' => true,
        'business_id' => 'biz-global',
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v22.0/111222333'
        && $request->hasHeader('Authorization', 'Bearer global-token'));
});

test('test-whatsapp resolves global mode even without explicit mode parameter', function () {
    SystemIntegration::create([
        'provider' => 'whatsapp',
        'whatsapp_phone_number_id' => '444555666',
        'whatsapp_access_token' => 'official-token',
        'is_active' => true,
    ]);

    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_mode' => 'global',
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/444555666' => Http::response([
            'id' => '444555666',
            'business' => ['id' => 'biz-official'],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->postJson(route('channel-credentials.test-whatsapp'))
        ->assertOk()
        ->assertJson(['success' => true, 'business_id' => 'biz-official']);

    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v22.0/444555666'
        && $request->hasHeader('Authorization', 'Bearer official-token'));
});

test('send-whatsapp-test-message uses the official global credentials', function () {
    SystemIntegration::create([
        'provider' => 'whatsapp',
        'whatsapp_phone_number_id' => '777888999',
        'whatsapp_access_token' => 'global-send-token',
        'whatsapp_api_version' => 'v22.0',
        'is_active' => true,
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/777888999/messages' => Http::response([
            'messages' => [['id' => 'wamid.global123']],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->postJson(
        route('channel-credentials.send-whatsapp-test-message'),
        ['whatsapp_to' => '+34600123456']
    );

    $response->assertOk()->assertJson(['success' => true]);

    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v22.0/777888999/messages'
        && $request->hasHeader('Authorization', 'Bearer global-send-token')
        && $request['to'] === '+34600123456');
});

test('send-whatsapp-test-message uses global config when tenant mode is global', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_mode' => 'global',
        'whatsapp_phone_number_id' => 'custom-phone',
        'whatsapp_access_token' => 'custom-token',
    ]);

    SystemIntegration::create([
        'provider' => 'whatsapp',
        'whatsapp_phone_number_id' => 'global-phone',
        'whatsapp_access_token' => 'global-token',
        'is_active' => true,
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/global-phone/messages' => Http::response([
            'messages' => [['id' => 'wamid.global456']],
        ], 200),
    ]);

    $this->actingAs($this->user)->postJson(
        route('channel-credentials.send-whatsapp-test-message'),
        ['whatsapp_to' => '+34600123456']
    )->assertOk()->assertJson(['success' => true]);

    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v22.0/global-phone/messages'
        && $request->hasHeader('Authorization', 'Bearer global-token'));
});

test('send-whatsapp-test-message respects explicit global mode over stored custom credentials', function () {
    ChannelCredential::create([
        'owner_id' => $this->user->getOwnerId(),
        'whatsapp_mode' => 'custom',
        'whatsapp_phone_number_id' => 'custom-phone',
        'whatsapp_access_token' => 'custom-token',
    ]);

    SystemIntegration::create([
        'provider' => 'whatsapp',
        'whatsapp_phone_number_id' => 'official-phone',
        'whatsapp_access_token' => 'official-token',
        'is_active' => true,
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/official-phone/messages' => Http::response([
            'messages' => [['id' => 'wamid.official789']],
        ], 200),
    ]);

    $this->actingAs($this->user)->postJson(
        route('channel-credentials.send-whatsapp-test-message'),
        [
            'whatsapp_to' => '+34600123456',
            'mode' => 'global',
        ]
    )->assertOk()->assertJson(['success' => true]);

    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v22.0/official-phone/messages'
        && $request->hasHeader('Authorization', 'Bearer official-token'));
});

test('test-whatsapp rate limited', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->user)->post(route('channel-credentials.test-whatsapp'), [], [
            'Accept' => 'application/json',
        ]);
    }

    $response = $this->actingAs($this->user)->post(route('channel-credentials.test-whatsapp'), [], [
        'Accept' => 'application/json',
    ]);

    $response->assertStatus(429);
});
