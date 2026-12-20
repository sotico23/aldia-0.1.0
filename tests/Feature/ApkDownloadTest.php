<?php

use App\Models\User;
use App\Models\WebSetting;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
        ->post(route('configuracion-web.pages.update'), [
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

test('la visibilidad guardada en Páginas persiste al recargar y llega al inicio', function (bool $visible) {
    $flag = $visible ? '1' : '0';
    $this->settings->update([
        'nav_quienes_somos_visible' => ! $visible,
        'nav_feedback_visible' => ! $visible,
        'nav_fundacion_visible' => ! $visible,
        'web_terminos_visible' => ! $visible,
        'web_privacidad_visible' => ! $visible,
        'web_contacto_visible' => ! $visible,
        'apk_download_visible' => ! $visible,
        'app_name' => 'Nombre original',
        'apk_repartidor_file' => '/storage/apks/actual.apk',
    ]);
    $this->get('/')->assertOk();

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'app_name' => 'No pertenece a Páginas',
        'nav' => [
            'quienes_somos_visible' => $flag,
            'feedback_visible' => $flag,
            'fundacion_visible' => $flag,
            'terminos_visible' => $flag,
            'privacidad_visible' => $flag,
            'contacto_visible' => $flag,
        ],
        'apk' => ['download_visible' => $flag],
    ])->assertRedirect('/configuracion-web')->assertSessionHasNoErrors();

    $this->get('/configuracion-web')->assertInertia(fn ($page) => $page
        ->where('settings.nav_quienes_somos_visible', $visible)
        ->where('settings.nav_feedback_visible', $visible)
        ->where('settings.nav_fundacion_visible', $visible)
        ->where('settings.web_terminos_visible', $visible)
        ->where('settings.web_privacidad_visible', $visible)
        ->where('settings.web_contacto_visible', $visible)
        ->where('settings.apk_download_visible', $visible)
        ->where('settings.apk_repartidor_file', '/storage/apks/actual.apk')
        ->where('settings.app_name', 'Nombre original')
    );
    $response = $visible ? $this->get('/feedback') : $this->actingAsGuest()->get('/');
    $response->assertInertia(fn ($page) => $page
        ->where('nav.quienes_somos_visible', $visible)
        ->where('nav.feedback_visible', $visible)
        ->where('nav.fundacion_visible', $visible)
        ->where('nav.terminos_visible', $visible)
        ->where('nav.privacidad_visible', $visible)
        ->where('nav.contacto_visible', $visible)
        ->where('nav.apk_visible', $visible)
    );
    $this->actingAs($this->usuario)->get('/')->assertRedirectToRoute('dashboard');
    if ($visible) {
        $this->get('/terminos')->assertInertia(fn ($page) => $page->where('nav.apk_visible', false));
    }
})->with([true, false]);

test('guardar una página individual conserva las demás y las fotos de los APK', function () {
    $this->settings->update([
        'nav_quienes_somos_visible' => true,
        'nav_feedback_visible' => false,
        'web_contacto_visible' => false,
        'apk_download_visible' => true,
        'apk_east_photo_1' => '/storage/apk-photos/actual.png',
    ]);

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'nav' => ['quienes_somos_visible' => '0'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->settings->refresh())
        ->nav_quienes_somos_visible->toBeFalse()
        ->nav_feedback_visible->toBeFalse()
        ->web_contacto_visible->toBeFalse()
        ->apk_download_visible->toBeTrue()
        ->apk_east_photo_1->toBe('/storage/apk-photos/actual.png');
});

test('dos fotos multipart se guardan juntas y un valor vacío quita una foto sin modificar el otro APK', function () {
    Storage::fake('public');
    $this->settings->update([
        'apk_east_photo_1' => '/storage/apk-photos/anterior.png',
        'apk_repartidor_photo_1' => '/storage/apk-photos/reparto.png',
    ]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4WQAAAAASUVORK5CYII=');

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'apk' => [
            'east' => [
                'photo_1' => '',
                'photo_2' => '',
                'photo_2_file' => UploadedFile::fake()->createWithContent('segunda.png', $png),
                'photo_3' => '',
                'photo_3_file' => UploadedFile::fake()->createWithContent('tercera.png', $png),
            ],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->settings->refresh();
    expect($this->settings->apk_east_photo_1)->toBeNull();
    expect($this->settings->apk_repartidor_photo_1)->toBe('/storage/apk-photos/reparto.png');
    foreach ([$this->settings->apk_east_photo_2, $this->settings->apk_east_photo_3] as $url) {
        expect($url)->toStartWith('/storage/apk-photos/');
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $url));
    }
});

test('la migración restaura las columnas de Feedback y permite guardar Páginas', function () {
    Schema::table('web_settings', fn ($table) => $table->dropColumn([
        'nav_feedback_visible', 'nav_feedback_label', 'nav_feedback_content', 'nav_feedback_image', 'nav_feedback_subtitle',
    ]));
    $migration = require database_path('migrations/2026_12_13_044042_restore_feedback_page_columns_in_web_settings_table.php');
    $migration->up();

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'nav' => [
            'feedback_visible' => '0',
            'feedback_label' => 'Opiniones',
            'feedback_content' => 'Envía tus comentarios.',
            'feedback_image' => '/storage/branding/feedback.png',
            'feedback_subtitle' => 'Tu experiencia',
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $migration->up();
    expect($this->settings->refresh())
        ->nav_feedback_visible->toBeFalse()
        ->nav_feedback_label->toBe('Opiniones')
        ->nav_feedback_content->toBe('Envía tus comentarios.')
        ->nav_feedback_image->toBe('/storage/branding/feedback.png')
        ->nav_feedback_subtitle->toBe('Tu experiencia');
});

test('guardar con el esquema antiguo muestra las migraciones pendientes y no cambia la visibilidad', function () {
    Schema::table('web_settings', fn ($table) => $table->dropColumn('apk_east_photo_5'));
    $this->settings->update(['nav_quienes_somos_visible' => true]);

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'nav' => ['quienes_somos_visible' => '0'],
        'apk' => ['east' => ['photo_5' => '/storage/apk-photos/imagen.png']],
    ])->assertRedirect()->assertSessionHasErrors(['pages']);

    expect($this->settings->refresh()->nav_quienes_somos_visible)->toBeTrue();
});

test('si falla una subida múltiple conserva la foto anterior y limpia la subida parcial', function () {
    $this->settings->update(['apk_east_photo_1' => '/storage/apk-photos/anterior.png']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a4WQAAAAASUVORK5CYII=');
    $disk = Mockery::mock(FilesystemAdapter::class);
    Storage::shouldReceive('disk')->with('public')->andReturn($disk);
    $disk->shouldReceive('putFileAs')->twice()->andReturn('apk-photos/nueva.png', false);
    $disk->shouldReceive('delete')->once()->with(['apk-photos/nueva.png'])->andReturnTrue();

    $this->actingAs($this->master)->post(route('configuracion-web.pages.update'), [
        'apk' => ['east' => [
            'photo_1_file' => UploadedFile::fake()->createWithContent('primera.png', $png),
            'photo_2_file' => UploadedFile::fake()->createWithContent('segunda.png', $png),
        ]],
    ])->assertRedirect()->assertSessionHasErrors(['apk.east.photo_2_file']);

    expect($this->settings->refresh()->apk_east_photo_1)->toBe('/storage/apk-photos/anterior.png');
});

test('el editor ofrece los textos iniciales sin guardarlos sobre los de la empresa', function () {
    $this->settings->update(['nav_feedback_content' => '<p>&nbsp;</p>', 'web_contacto_content' => '<p>Canal propio</p>']);
    $this->actingAs($this->master)->get('/configuracion-web')->assertInertia(fn ($page) => $page
        ->where('settings.nav_feedback_content', config('public-pages.feedback'))
        ->where('settings.web_contacto_content', '<p>Canal propio</p>'));
    expect($this->settings->fresh()->nav_feedback_content)->toBe('<p>&nbsp;</p>');
});

test('las páginas públicas usan contenido inicial y conservan el personalizado', function (string $path, string $field, string $heading) {
    $this->settings->update([$field => '<p>Contenido en construcción.</p>']);
    $this->get($path)->assertInertia(fn ($page) => $page
        ->where('content', fn ($content) => str_contains($content, $heading))
        ->where('nav.terminos', 'Términos y Condiciones')
        ->where('nav.privacidad', 'Política de Privacidad')
        ->where('nav.apk_visible', false)
    );

    $this->settings->update([$field => '<p>Contenido preparado por RedCliente.</p>']);
    $this->get($path)->assertInertia(fn ($page) => $page
        ->where('content', '<p>Contenido preparado por RedCliente.</p>')
    );
})->with([
    ['/quienes-somos', 'nav_quienes_somos_content', 'Una venta, varias personas'],
    ['/feedback', 'nav_feedback_content', 'Cuéntanos la última vez'],
    ['/fundacion', 'nav_fundacion_content', 'Una primera idea para un taller'],
    ['/terminos', 'web_terminos_content', 'Cuenta y acceso'],
    ['/privacidad', 'web_privacidad_content', 'Consultas y solicitudes'],
    ['/contacto', 'web_contacto_content', 'Antes de escribirnos'],
]);

test('contacto usa el WhatsApp configurado', function () {
    $this->settings->update(['whatsapp_contact_url' => 'https://wa.me/56912345678']);

    $this->get('/contacto')->assertInertia(fn ($page) => $page
        ->where('whatsapp_contact_url', 'https://wa.me/56912345678')
    );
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
            ->where('title', 'Descarga de APKs')
            ->where('nav.apk_visible', true)
            ->where('apk.download_visible', true)
            ->where('apk.east.title', 'Descargar App RedCliente')
            ->where('apk.repartidor.title', 'Descargar App Repartidores')
        );
});
