<?php

use App\Models\PushDevice;
use App\Models\User;

it('registers and removes a customer push device with its api token', function () {
    $user = User::factory()->create();
    $plainToken = $user->createToken('aldia_eats')->plainTextToken;
    $pushToken = str_repeat('a', 32);

    $this->withToken($plainToken)
        ->postJson('/api/v1/push-device', ['token' => $pushToken])
        ->assertOk()
        ->assertJsonPath('success', true);

    $device = PushDevice::query()->where('token_hash', hash('sha256', $pushToken))->firstOrFail();
    expect($device->user_id)->toBe($user->id);

    $this->withToken($plainToken)
        ->deleteJson('/api/v1/push-device', ['token' => $pushToken])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(PushDevice::query()->whereKey($device->id)->exists())->toBeFalse();
});
