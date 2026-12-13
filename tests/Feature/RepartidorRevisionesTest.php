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
