<?php

use Illuminate\Support\Facades\Event;

it('rejects whatsapp webhook POST when app_secret is not configured', function () {
    config()->set('services.whatsapp.app_secret', null);

    $this->postJson(route('webhooks.whatsapp'), ['entry' => []])
        ->assertNotFound();
});

it('rejects whatsapp webhook POST with invalid signature', function () {
    config()->set('services.whatsapp.app_secret', 'test-secret');

    $this->postJson(route('webhooks.whatsapp'), ['entry' => []], [
        'X-Hub-Signature-256' => 'sha256=invalid',
    ])->assertForbidden();
});

it('accepts whatsapp webhook POST with valid signature', function () {
    Event::fake();
    config()->set('services.whatsapp.app_secret', 'test-secret');

    $payload = ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => []]]]]]];
    $raw = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature = 'sha256='.hash_hmac('sha256', $raw, 'test-secret');

    $this->call('POST', route('webhooks.whatsapp'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature,
    ], $raw)->assertOk()->assertJson(['status' => 'ok']);
});

it('rejects telegram webhook POST when secret token is not configured', function () {
    config()->set('services.telegram.webhook_secret_token', null);

    $this->postJson(route('webhooks.telegram'), ['message' => ['text' => 'hi']])
        ->assertStatus(503);
});

it('rejects telegram webhook POST with invalid secret token', function () {
    config()->set('services.telegram.webhook_secret_token', 'expected-secret');

    $this->postJson(route('webhooks.telegram'), ['message' => ['text' => 'hi']], [
        'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
    ])->assertUnauthorized();
});
