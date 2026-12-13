<?php

use App\Models\Conductor;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    // El primer usuario del tenant recibe Super Admin; se consume con un dummy.
    User::factory()->create(['email' => 'bootstrap-flota@test.local']);

    $this->admin = User::factory()->create();

    foreach ([
        'flota.conductores.viewAny',
        'flota.conductores.create',
        'flota.conductores.edit',
        'flota.conductores.delete',
    ] as $permiso) {
        $this->admin->givePermissionTo(
            Permission::firstOrCreate(['name' => $permiso], ['guard_name' => 'web'])
        );
    }
});

test('asigna un vehículo disponible al registrar un conductor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    $this->actingAs($this->admin)->post('/conductores', [
        'nombre' => 'Conductor Flota',
        'estado' => 'activo',
        'vehiculo_id' => $vehiculo->id,
    ])->assertRedirect(route('conductores.index'));

    $conductor = Conductor::where('nombre', 'Conductor Flota')->firstOrFail();

    expect((int) $conductor->vehiculo_id)->toBe($vehiculo->id)
        ->and($vehiculo->fresh()->estado)->toBe('en_ruta');
});

test('rechaza asignar un vehículo no disponible', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'mantenimiento',
    ]);

    $this->actingAs($this->admin)->post('/conductores', [
        'nombre' => 'Conductor Sin Flota',
        'estado' => 'activo',
        'vehiculo_id' => $vehiculo->id,
    ])->assertSessionHasErrors('vehiculo_id');

    expect(Conductor::where('nombre', 'Conductor Sin Flota')->exists())->toBeFalse()
        ->and($vehiculo->fresh()->estado)->toBe('mantenimiento');
});

test('rechaza un vehículo que pertenece a otra empresa', function () {
    $otraEmpresa = User::factory()->create();
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $otraEmpresa->getOwnerId(),
        'estado' => 'disponible',
    ]);

    $this->actingAs($this->admin)->post('/conductores', [
        'nombre' => 'Conductor Ajeno',
        'estado' => 'activo',
        'vehiculo_id' => $vehiculo->id,
    ])->assertSessionHasErrors('vehiculo_id');

    expect(Conductor::where('nombre', 'Conductor Ajeno')->exists())->toBeFalse();
});

test('actualiza el vehículo del conductor liberando el anterior', function () {
    $anterior = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'en_ruta',
    ]);
    $nuevo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    $conductor = Conductor::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'vehiculo_id' => $anterior->id,
    ]);

    $this->actingAs($this->admin)->put("/conductores/{$conductor->id}", [
        'vehiculo_id' => $nuevo->id,
    ])->assertRedirect(route('conductores.index'));

    expect($anterior->fresh()->estado)->toBe('disponible')
        ->and($nuevo->fresh()->estado)->toBe('en_ruta')
        ->and((int) $conductor->fresh()->vehiculo_id)->toBe($nuevo->id);
});

test('puede quitar el vehículo de un conductor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'en_ruta',
    ]);

    $conductor = Conductor::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'vehiculo_id' => $vehiculo->id,
    ]);

    $this->actingAs($this->admin)->put("/conductores/{$conductor->id}", [
        'vehiculo_id' => null,
    ])->assertRedirect(route('conductores.index'));

    expect($conductor->fresh()->vehiculo_id)->toBeNull()
        ->and($vehiculo->fresh()->estado)->toBe('disponible');
});

test('libera el vehículo al eliminar el conductor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'en_ruta',
    ]);

    $conductor = Conductor::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'vehiculo_id' => $vehiculo->id,
    ]);

    $this->actingAs($this->admin)->delete("/conductores/{$conductor->id}")
        ->assertRedirect(route('conductores.index'));

    expect(Conductor::find($conductor->id))->toBeNull()
        ->and($vehiculo->fresh()->estado)->toBe('disponible');
});

test('el listado de conductores comparte los vehículos de la flota', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    $this->actingAs($this->admin)->get('/conductores')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Backend/Conductores/Index')
            ->has('vehiculos', 1)
            ->where('vehiculos.0.placa', $vehiculo->placa)
            ->where('vehiculos.0.estado', 'disponible'));
});
