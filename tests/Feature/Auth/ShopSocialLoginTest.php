<?php

use App\Models\User;
use App\Support\ShopAuthSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\FacebookProvider;
use Laravel\Socialite\Two\GoogleProvider;

uses(RefreshDatabase::class);

test('mobile OAuth returns through the APK without a web session', function (string $name, string $driver) {
    $user = User::factory()->create();
    ShopAuthSettings::save(['mobile_token_minutes' => 30], $user->id);
    config(["services.{$name}" => [
        'client_id' => 'testing-client',
        'client_secret' => 'testing-secret',
        'redirect' => url("/auth/{$name}/callback"),
    ]]);

    $verifier = str_repeat('a', 43);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $mobileState = str_repeat('b', 43);
    $start = $this->get('/shop/auth/'.$name.'?'.http_build_query([
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => $mobileState,
    ]))->assertRedirect()->assertCookieMissing(config('session.cookie'));

    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $oauth);
    expect($oauth['state'])->toStartWith('mobile_shop_')->not->toBe($mobileState);
    expect($oauth['redirect_uri'])->toBe(url("/auth/{$name}/callback"));
    $this->flushSession();

    $otherProvider = $name === 'google' ? 'facebook' : 'google';
    $this->get("/auth/{$otherProvider}/callback?state=".$oauth['state'])->assertStatus(400);

    $socialEmail = 'mobile-oauth@example.com';
    $identity = Mockery::mock(SocialiteUser::class);
    $identity->shouldReceive('getEmail')->andReturn($socialEmail);
    $identity->shouldReceive('getName')->andReturn('Mobile OAuth User');
    $identity->shouldReceive('getNickName')->andReturn(null);
    $identity->shouldReceive('getAvatar')->andReturn(null);
    $mock = Mockery::mock($driver);
    $mock->shouldReceive('stateless')->once()->andReturnSelf();
    $mock->shouldReceive('user')->once()->andReturn($identity);
    Socialite::shouldReceive('buildProvider')->with($driver, Mockery::type('array'))->once()->andReturn($mock);

    $callback = "/auth/{$name}/callback?state=".$oauth['state'].'&code=provider-code';
    $response = $this->get($callback)->assertRedirect()->assertCookieMissing(config('session.cookie'));
    $this->assertGuest();
    $this->get($callback)->assertStatus(400);
    $location = parse_url($response->headers->get('Location'));
    expect($location['scheme'])->toBe('cl.redcliente.shop');
    expect($location['host'])->toBe('auth');
    parse_str($location['query'], $query);
    expect($query['state'])->toBe($mobileState);

    $endpoint = '/api/v1/auth/shop/exchange';
    $input = ['code' => $query['code'], 'code_verifier' => $verifier];
    $this->postJson($endpoint, array_replace($input, ['code_verifier' => str_repeat('c', 43)]))->assertUnauthorized();
    $oauthUser = User::where('email', $socialEmail)->firstOrFail();
    $token = $this->postJson($endpoint, $input)->assertOk()->assertJsonPath('data.user.id', $oauthUser->id);
    expect(now()->diffInMinutes(Carbon::parse($token->json('data.expires_at'))))->toBeGreaterThan(29)->toBeLessThanOrEqual(30);
    $this->postJson($endpoint, $input)->assertUnauthorized();
})->with([
    'google' => ['google', GoogleProvider::class],
    'facebook' => ['facebook', FacebookProvider::class],
]);

test('mobile start ignores a callback supplied by the client', function () {
    config(['services.google' => [
        'client_id' => 'testing-client', 'client_secret' => 'testing-secret', 'redirect' => url('/auth/google/callback'),
    ]]);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', str_repeat('a', 43), true)), '+/', '-_'), '=');
    $start = $this->get('/shop/auth/google?'.http_build_query([
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'state' => str_repeat('b', 43),
        'callback' => 'https://evil.example/auth',
        'redirect_uri' => 'https://evil.example/auth',
    ]))->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $oauth);

    $this->get('/auth/google/callback?error=access_denied&state='.$oauth['state'])
        ->assertRedirect()
        ->assertCookieMissing(config('session.cookie'))
        ->assertHeader('Location', 'cl.redcliente.shop://auth?error=provider_failed&state='.str_repeat('b', 43));
});

test('a cancellation returns to older APKs and consumes OAuth state', function () {
    config(['services.google' => [
        'client_id' => 'testing-client', 'client_secret' => 'testing-secret', 'redirect' => url('/auth/google/callback'),
    ]]);
    $challenge = hash('sha256', str_repeat('a', 43));
    $start = $this->get('/shop/auth/google?challenge='.$challenge)->assertRedirect();
    parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $oauth);
    $callback = '/auth/google/callback?error=access_denied&state='.$oauth['state'];
    $this->get($callback)->assertRedirect('cl.redcliente.shop://auth?error=provider_failed&state='.$challenge)
        ->assertCookieMissing(config('session.cookie'));
    $this->get($callback)->assertStatus(400);
    $this->assertGuest();
});
