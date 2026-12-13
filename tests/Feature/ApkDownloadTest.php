<?php

use App\Models\User;
use App\Models\WebSetting;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    Permission::firstOrCreate(['name' => 'admin.web-settings.viewAny', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'admin.web-settings.edit', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Usuario', 'guard_name' => 'web']);

    $this->master = User::factory()->create(['creator_id' => null]);
    $this->master->assignRole('Master');
    $this->master->givePermissionTo([
        'admin.web-settings.viewAny',
        'admin.web-settings.edit',
    ]);

    $this->usuario = User::factory()->create(['creator_id' => null]);
    $this->usuario->assignRole('Usuario');

    WebSetting::clearCache();
    $this->settings = WebSetting::factory()->create();
});

test('welcome page passes the feedback icon image to the header nav', function () {
    $this->settings->update([
        'nav_feedback_icon_image' => '/storage/branding/feedback-icon.png',
    ]);
    WebSetting::clearCache();

    $this->get('/')->assertInertia(fn ($page) => $page
        ->component('WelcomeNew')
        ->where('nav.feedback_icon_image', '/storage/branding/feedback-icon.png')
        ->where('nav.feedback', 'Feedback')
    );
});

test('apk download settings can be saved from configuracion web paginas', function () {
    $this->actingAs($this->master)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->put("/configuracion-web/{$this->settings->id}", [
            'app_name' => 'RedCliente',
            'app_title' => 'RedCliente ERP',
            'timezone' => 'America/Lima',
            'locale' => 'es',
            'currency' => 'PEN',
            'currency_symbol' => 'S/',
            'apk' => [
                'download_visible' => true,
                'east' => [
                    'title' => 'Descargar App RedCliente',
                    'subtitle' => 'App para clientes',
                    'file' => '/storage/apks/east.apk',
                    'photos_count' => 5,
                    'photo_1' => '/storage/apk-photos/east1.png',
                    'photo_2' => '/storage/apk-photos/east2.png',
                    'photo_3' => '/storage/apk-photos/east3.png',
                    'photo_4' => '/storage/apk-photos/east4.png',
                    'photo_5' => '/storage/apk-photos/east5.png',
                ],
                'repartidor' => [
                    'title' => 'Descargar App Repartidores',
                    'subtitle' => 'App para repartidores',
                    'file' => '/storage/apks/repartidor.apk',
                    'photos_count' => 3,
                    'photo_1' => '/storage/apk-photos/rep1.png',
                    'photo_2' => '/storage/apk-photos/rep2.png',
                    'photo_3' => '/storage/apk-photos/rep3.png',
                ],
            ],
        ])
        ->assertRedirect('/configuracion-web');

    $this->settings->refresh();

    expect($this->settings->apk_download_visible)->toBeTrue();
    expect($this->settings->apk_east_title)->toBe('Descargar App RedCliente');
    expect($this->settings->apk_east_subtitle)->toBe('App para clientes');
    expect($this->settings->apk_east_file)->toBe('/storage/apks/east.apk');
    expect($this->settings->apk_east_photos_count)->toBe(5);
    expect($this->settings->apk_east_photo_5)->toBe('/storage/apk-photos/east5.png');
    expect($this->settings->apk_repartidor_title)->toBe('Descargar App Repartidores');
    expect($this->settings->apk_repartidor_file)->toBe('/storage/apks/repartidor.apk');
    expect($this->settings->apk_repartidor_photos_count)->toBe(3);
    expect($this->settings->apk_repartidor_photo_3)->toBe('/storage/apk-photos/rep3.png');
});

test('apk download page is only visible to masters', function () {
    $this->settings->update(['apk_download_visible' => true]);
    WebSetting::clearCache();

    // Usuario autenticado pero no Master recibe 403
    $this->actingAs($this->usuario)
        ->get('/descarga-apk')
        ->assertStatus(403);

    // Master puede acceder a la vista de descarga
    $this->actingAs($this->master)
        ->get('/descarga-apk')
        ->assertInertia(fn ($page) => $page
            ->component('Frontend/ApkDownload')
            ->where('apk.download_visible', true)
            ->where('apk.east.title', 'Descargar App RedCliente')
            ->where('apk.repartidor.title', 'Descargar App Repartidores')
        );
});
