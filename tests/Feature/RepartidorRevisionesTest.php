<?php

use App\Livewire\Admin\RepartidorRevisiones;
use App\Models\Repartidor;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    foreach (['admin.web-settings.viewAny', 'admin.usuarios.viewAny', 'admin.usuarios.edit'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }
    Role::firstOrCreate(['name' => 'Master', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => Repartidor::defaultRole(), 'guard_name' => 'web']);

    $this->master = User::factory()->create(['creator_id' => null, 'is_active' => true]);
    $this->master->assignRole('Master');

    Event::fake();
});

function revisionRepartidor(array $attributes = []): Repartidor
{
    $user = User::factory()->create(['creator_id' => null, 'is_active' => true]);

    return Repartidor::create(array_merge([
        'owner_id' => User::query()->firstOrFail()->id,
        'user_id' => $user->id,
        'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
    ], $attributes));
}

test('la ruta forces full page navigation para peticiones inertia', function () {
    $response = $this->actingAs($this->master)
        ->get('/admin/repartidores/revision', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']);

    // Inertia::location() devuelve 409 con la cabecera X-Inertia-Location.
    $response->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('admin.repartidores.revision'));
});

test('la ruta renderiza el componente livewire en navegacion normal', function () {
    $this->actingAs($this->master)
        ->get('/admin/repartidores/revision')
        ->assertOk()
        ->assertSee('Revisión de Repartidores');
});

test('el submenu de administracion incluye la revision de repartidores en ambos navigadores', function () {
    $sidebar = file_get_contents(config_path('sidebar-navigation.php'));
    $reactNav = file_get_contents(resource_path('js/config/navigation.ts'));

    expect($sidebar)->toContain('Revisión de Repartidores')
        ->toContain('/admin/repartidores/revision')
        ->and($reactNav)->toContain('Revisión de Repartidores')
        ->toContain('/admin/repartidores/revision');
});

test('muestra contadores por estado y permite filtrar', function () {
    revisionRepartidor();
    revisionRepartidor(['resubmission_count' => 2, 'resubmitted_at' => now()]);
    revisionRepartidor(['approval_status' => Repartidor::APPROVAL_APPROVED]);
    revisionRepartidor(['approval_status' => Repartidor::APPROVAL_REJECTED, 'rejected_reason' => 'Falta licencia']);
    revisionRepartidor(['approval_status' => Repartidor::APPROVAL_APPROVED, 'is_blocked' => true, 'blocked_reason' => 'Fraude']);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->assertSee('Revisión de Repartidores')
        ->assertSee('Pendientes')
        ->assertSee('Reenviados')
        ->assertSee('Aprobados')
        ->assertSee('Rechazados')
        ->assertSee('Bloqueados')
        ->call('setEstado', 'resubmitted')
        ->assertSet('estado', 'resubmitted')
        ->call('setEstado', 'blocked')
        ->assertSet('estado', 'blocked');
});

test('aprueba un repartidor pendiente y registra la revision', function () {
    $repartidor = revisionRepartidor();

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('aprobar', $repartidor->id)
        ->assertSet('flashMessage', 'Repartidor aprobado correctamente.');

    $repartidor->refresh();
    expect($repartidor->approval_status)->toBe(Repartidor::APPROVAL_APPROVED)
        ->and($repartidor->estado)->toBe('disponible')
        ->and($repartidor->reviewed_at)->not->toBeNull()
        ->and($repartidor->reviewed_by)->toBe($this->master->id)
        ->and($repartidor->user->hasRole(Repartidor::defaultRole()))->toBeTrue();
});

test('rechaza con motivo visible para el reenvio', function () {
    $repartidor = revisionRepartidor();

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('abrirAccion', $repartidor->id, 'rechazar')
        ->set('motivo', 'La cédula está vencida')
        ->call('rechazar');

    $repartidor->refresh();
    expect($repartidor->approval_status)->toBe(Repartidor::APPROVAL_REJECTED)
        ->and($repartidor->rejected_reason)->toBe('La cédula está vencida')
        ->and($repartidor->reviewed_by)->toBe($this->master->id);
});

test('bloquea y desbloquea registrando el motivo', function () {
    $repartidor = revisionRepartidor(['approval_status' => Repartidor::APPROVAL_APPROVED]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('abrirAccion', $repartidor->id, 'bloquear')
        ->set('motivo', 'Uso indebido de la plataforma')
        ->call('bloquear');

    $repartidor->refresh();
    expect($repartidor->is_blocked)->toBeTrue()
        ->and($repartidor->reviewStatus())->toBe(Repartidor::REVIEW_BLOCKED)
        ->and($repartidor->blocked_reason)->toBe('Uso indebido de la plataforma')
        ->and($repartidor->is_online)->toBeFalse();

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('desbloquear', $repartidor->id);

    $repartidor->refresh();
    expect($repartidor->is_blocked)->toBeFalse()
        ->and($repartidor->blocked_reason)->toBeNull()
        ->and($repartidor->reviewStatus())->toBe(Repartidor::REVIEW_APPROVED);
});

test('un reenvio de documentos pasa a nueva revision y conserva el contador', function () {
    Storage::fake('public');
    Storage::fake('local');

    $driver = User::factory()->create(['creator_id' => null, 'is_active' => true]);
    $repartidor = Repartidor::create([
        'owner_id' => User::query()->firstOrFail()->id,
        'user_id' => $driver->id,
        'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_REJECTED,
        'rejected_reason' => 'Documento ilegible',
    ]);

    Sanctum::actingAs($driver);

    $this->postJson('/api/v1/driver/documents', [
        'tipo' => 'cedula_frontal',
        'archivo' => UploadedFile::fake()->create('cedula.png', 5, 'image/png'),
    ])->assertOk();

    $repartidor->refresh();
    expect($repartidor->approval_status)->toBe(Repartidor::APPROVAL_PENDING)
        ->and($repartidor->resubmission_count)->toBe(1)
        ->and($repartidor->resubmitted_at)->not->toBeNull()
        ->and($repartidor->rejected_reason)->toBeNull()
        ->and($repartidor->reviewStatus())->toBe(Repartidor::REVIEW_RESUBMITTED);
});

test('un administrador sin rol master puede ver pero no decidir', function () {
    $admin = User::factory()->create(['creator_id' => null, 'is_active' => true]);
    $admin->givePermissionTo(Permission::findOrCreate('admin.web-settings.viewAny', 'web'));
    $admin->refresh();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    expect($admin->can('admin.web-settings.viewAny'))->toBeTrue();

    $repartidor = revisionRepartidor(['owner_id' => $admin->getOwnerId()]);

    Livewire::actingAs($admin)
        ->test(RepartidorRevisiones::class)
        ->assertSuccessful()
        ->call('aprobar', $repartidor->id)
        ->assertForbidden();

    expect($repartidor->fresh()->approval_status)->toBe(Repartidor::APPROVAL_PENDING);
});

test('el detalle lista todos los documentos y marca como no enviados los opcionales', function () {
    Storage::fake('public');
    Storage::fake('local');
    Storage::disk('public')->put('driver-documents/1/cedula.png', 'contenido');
    Storage::disk('public')->put('driver-documents/1/reverso.png', 'contenido');
    Storage::disk('public')->put('driver-documents/1/licencia.pdf', 'contenido');

    $repartidor = revisionRepartidor([
        'documentos' => [
            'cedula_frontal' => ['tipo' => 'cedula_frontal', 'nombre' => 'cedula.png', 'path' => 'driver-documents/1/cedula.png', 'disk' => 'public', 'subido_at' => now()->toISOString()],
            'cedula_reverso' => ['tipo' => 'cedula_reverso', 'nombre' => 'reverso.png', 'path' => 'driver-documents/1/reverso.png', 'disk' => 'public'],
            'licencia' => ['tipo' => 'licencia', 'nombre' => 'licencia.pdf', 'path' => 'driver-documents/1/licencia.pdf', 'disk' => 'public'],
        ],
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Cédula de identidad · frontal')
        ->assertSee('Cédula de identidad · reverso')
        ->assertSee('Licencia de conducir')
        ->assertSee('Certificado de antecedentes penales')
        ->assertSee('Foto del vehículo')
        ->assertSee('Permiso de circulación')
        ->assertSee('No enviado')
        ->assertSee('Abrir');
});

test('el detalle tolera claves historicas y documentos con valor URL', function () {
    Storage::fake('public');
    Storage::fake('local');

    $repartidor = revisionRepartidor([
        'documentos' => [
            'cedula' => 'https://ejemplo.test/cedula-antigua.png',
            'certificado_antecedentes' => ['tipo' => 'antecedentes_penales', 'nombre' => 'antecedentes.pdf', 'path' => 'driver-documents/1/antecedentes.pdf', 'disk' => 'local'],
        ],
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Cédula de identidad · frontal')
        ->assertSee('Certificado de antecedentes penales')
        ->assertSee('cedula-antigua.png');
});

test('el detalle muestra antecedentes penales y foto del vehiculo con enlace real', function () {
    Storage::fake('public');
    Storage::fake('local');
    Storage::disk('local')->put('driver-documents/1/antecedentes.pdf', 'contenido');
    Storage::disk('public')->put('driver-documents/1/vehiculo.jpg', 'contenido');

    $repartidor = revisionRepartidor([
        'vehiculo_tipo' => 'moto',
        'radio_km' => 12,
        'documentos' => [
            'antecedentes_penales' => ['tipo' => 'antecedentes_penales', 'nombre' => 'antecedentes.pdf', 'path' => 'driver-documents/1/antecedentes.pdf', 'disk' => 'local'],
            'foto_vehiculo' => ['tipo' => 'foto_vehiculo', 'nombre' => 'vehiculo.jpg', 'path' => 'driver-documents/1/vehiculo.jpg', 'disk' => 'public'],
        ],
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Certificado de antecedentes penales')
        ->assertSee('antecedentes.pdf')
        ->assertSee('Foto del vehículo')
        ->assertSee('vehiculo.jpg')
        ->assertSee(route('admin.repartidores.documento', ['id' => $repartidor->id, 'tipo' => 'antecedentes_penales']), false)
        ->assertSee(route('admin.repartidores.documento', ['id' => $repartidor->id, 'tipo' => 'foto_vehiculo']), false)
        ->assertSee('Tipo: moto')
        ->assertSee('12.00 km');
});

test('un documento registrado sin archivo existente no ofrece enlace falso', function () {
    Storage::fake('public');

    $repartidor = revisionRepartidor([
        'documentos' => [
            'licencia' => ['tipo' => 'licencia', 'nombre' => 'licencia.pdf', 'path' => 'driver-documents/1/licencia.pdf', 'disk' => 'public'],
        ],
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Licencia de conducir')
        ->assertSee('Archivo no disponible');
});

test('el detalle y la búsqueda muestran el vehículo personal y sus fotos', function () {
    Storage::fake('public');
    $foto = 'repartidores/1/vehiculo/moto.jpg';
    Storage::disk('public')->put($foto, 'contenido');

    $repartidor = revisionRepartidor([
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'moto',
        'vehiculo_marca' => 'Honda',
        'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022,
        'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'AB123CD',
        'vehiculo_capacidad_carga' => 45.5,
        'vehiculo_fotos' => [$foto],
        'capacidad_max' => 3,
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->set('busqueda', 'AB123CD')
        ->assertSee($repartidor->user->name)
        ->set('busqueda', '')
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Vehículo personal')
        ->assertSee('Honda')
        ->assertSee('CB 190')
        ->assertSee('2022')
        ->assertSee('Rojo')
        ->assertSee('AB123CD')
        ->assertSee('45.5 kg')
        ->assertSee('Capacidad de pedidos: 3')
        ->assertSee(\App\Support\RepartidorVehiclePhotos::url($foto), false);
});

test('el detalle marca independiente y consentimiento no registrado sin inventar datos', function () {
    $driver = User::factory()->create(['creator_id' => null, 'is_active' => true]);
    $repartidor = Repartidor::create([
        'owner_id' => $driver->id,
        'user_id' => $driver->id,
        'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
        'vehiculo_tipo' => null,
        'antecedentes_aceptados_at' => null,
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Independiente / Sin código')
        ->assertSee('No registrado')
        ->assertSee('Pendientes')
        ->assertSee('Tipo: —')
        ->assertSee('Patente: —')
        ->assertSee('Radio: 10.00 km');
});

test('el detalle muestra empresa y consentimiento registrados', function () {
    $empresa = User::factory()->create(['creator_id' => null, 'is_active' => true, 'name' => 'Empresa RedCliente']);
    $driverUser = User::factory()->create([
        'creator_id' => $empresa->id,
        'owner_id' => $empresa->id,
        'is_active' => true,
    ]);
    $repartidor = Repartidor::create([
        'owner_id' => $empresa->id,
        'user_id' => $driverUser->id,
        'estado' => 'offline',
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_PENDING,
        'vehiculo_tipo' => 'moto',
        'radio_km' => 18,
        'antecedentes_aceptados_at' => now(),
    ]);

    Livewire::actingAs($this->master)
        ->test(RepartidorRevisiones::class)
        ->call('verDetalle', $repartidor->id)
        ->assertSee('Empresa RedCliente')
        ->assertSee('Aceptado')
        ->assertSee('Tipo: moto')
        ->assertSee('18.00 km');
});
