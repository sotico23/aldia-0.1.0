<?php

use App\Models\Setting;
use App\Models\User;
use App\Support\ShopAuthSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('only Master can manage login settings and bootstrap never returns secrets', function () {
    $url = '/configuracion-web/login-y-apk';
    $this->getJson($url)->assertUnauthorized();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));
    $this->actingAs($admin)->getJson($url)->assertForbidden();
    $this->putJson($url)->assertForbidden();
    $this->getJson($url.'/validar')->assertForbidden();

    $master = User::factory()->create();
    $master->assignRole(Role::findOrCreate('Master', 'web'));
    Log::spy();
    $this->actingAs($master)->get($url)->assertOk();
    $this->getJson($url.'/validar')->assertOk();
    $this->getJson('/api/app/config')->assertJsonPath('maintenance_enabled', false);

    $settings = array_replace(ShopAuthSettings::defaults(), [
        'google_client_id' => 'public-client-id',
        'google_client_secret' => 'secret-for-test',
        'maintenance_enabled' => true,
        'maintenance_message' => 'Volvemos pronto.',
        'registration_open' => false,
        'min_app_version' => '1.0.0',
        'latest_app_version' => '1.2.0',
    ]);
    $this->putJson($url, [...$settings, 'mobile_callback_uri' => 'https://example.com/auth'])
        ->assertUnprocessable()->assertJsonValidationErrors('mobile_callback_uri');
    $this->putJson($url, $settings)->assertRedirect();

    $row = Setting::where('key', 'shop_auth.google_client_secret')->firstOrFail();
    expect($row->is_encrypted)->toBeTrue();
    expect($row->getRawOriginal('value'))->not->toContain('secret-for-test');
    expect(config('services.google.client_secret'))->toBe('secret-for-test');
    Log::shouldHaveReceived('notice')->withArgs(fn ($message, $data) => ($data['actor_id'] ?? null) === $master->id
        && in_array('google_client_secret', $data['changed_keys'], true)
        && ! str_contains(json_encode($data), 'secret-for-test'));

    $this->getJson('/api/app/config')->assertOk()
        ->assertJsonPath('maintenance_enabled', true)
        ->assertJsonPath('registration_open', false)
        ->assertJsonPath('providers.google', false)
        ->assertJsonMissingPath('google_client_secret')
        ->assertJsonMissingPath('google_client_id')
        ->assertDontSee('secret-for-test');
});


test('only Master can save and publish APK identity', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    $url = '/configuracion-web/login-y-apk/identidad';
    $data = ['app' => 'drivers', 'name' => 'RedCliente Conductores', 'footer' => 'Operación Santiago'];

    $this->postJson($url, $data)->assertUnauthorized();
    $master = User::factory()->create();
    $master->assignRole(Role::findOrCreate('Master', 'web'));
    $this->actingAs($master)->postJson($url, [...$data, 'app' => 'invalid'])
        ->assertUnprocessable()->assertJsonValidationErrors('app');
    $this->post($url, [...$data, 'icon' => \Illuminate\Http\UploadedFile::fake()->image('icon.png', 256, 256)])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson('/api/v1/app/config')->assertOk()
        ->assertJsonPath('apk_branding.drivers.name', 'RedCliente Conductores')
        ->assertJsonPath('apk_branding.drivers.footer', 'Operación Santiago')
        ->assertJsonPath('apk_branding.eats.name', 'RedClienteShop');
    expect(\Illuminate\Support\Facades\Storage::disk('public')->files('branding/apk/drivers'))
        ->toHaveCount(1);
});