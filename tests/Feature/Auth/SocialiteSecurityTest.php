<?php

use App\Models\User;
use App\Notifications\TempPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

uses(RefreshDatabase::class);

test('Socialite callback does not send temp password notification', function () {
    Notification::fake();

    $socialiteUser = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    $socialiteUser->shouldReceive('getEmail')->andReturn('social@example.com');
    $socialiteUser->shouldReceive('getName')->andReturn('Social User');
    $socialiteUser->shouldReceive('getNickName')->andReturn('socialuser');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

    Socialite::shouldReceive('driver->user')->andReturn($socialiteUser);

    $response = $this->get('/auth/google/callback');

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();

    $user = User::where('email', 'social@example.com')->first();
    expect($user)->not->toBeNull();

    Notification::assertNotSentTo($user, TempPasswordNotification::class);
});

test('Socialite does not authenticate an existing account only by matching email', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'existing@example.com',
        'password' => Hash::make(Str::random(32)),
    ]);

    $originalPassword = $user->password;

    $socialiteUser = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    $socialiteUser->shouldReceive('getEmail')->andReturn('existing@example.com');
    $socialiteUser->shouldReceive('getName')->andReturn('Existing User');
    $socialiteUser->shouldReceive('getNickName')->andReturn('existinguser');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

    Socialite::shouldReceive('driver->user')->andReturn($socialiteUser);

    $response = $this->get('/auth/google/callback');

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error');
    $this->assertGuest();

    $user->refresh();
    expect($user->password)->toBe($originalPassword);

    Notification::assertNotSentTo($user, TempPasswordNotification::class);
});

test('Socialite new user created with random password hash, no notification', function () {
    Notification::fake();

    $socialiteUser = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    $socialiteUser->shouldReceive('getEmail')->andReturn('newuser@example.com');
    $socialiteUser->shouldReceive('getName')->andReturn('New User');
    $socialiteUser->shouldReceive('getNickName')->andReturn('newuser');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

    Socialite::shouldReceive('driver->user')->andReturn($socialiteUser);

    $response = $this->get('/auth/google/callback');

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();

    $user = User::where('email', 'newuser@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->password)->not->toBeNull();

    Notification::assertNotSentTo($user, TempPasswordNotification::class);
});

test('Socialite callback redirects to login when the OAuth state has expired', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

    $response = $this->get('/auth/facebook/callback');

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error', 'La sesión de autenticación expiró. Por favor, reintenta iniciar sesión.');
});

test('Socialite callback redirects to login when the provider fails', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new Exception('Provider unavailable'));

    $response = $this->get('/auth/facebook/callback');

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('error', 'No se pudo completar el inicio de sesión con Facebook. Inténtalo nuevamente.');
});
