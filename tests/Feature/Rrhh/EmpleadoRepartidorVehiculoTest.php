<?php

use App\Livewire\Empleados\Index as EmpleadosIndex;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    Role::firstOrCreate(['name' => Repartidor::defaultRole(), 'guard_name' => 'web']);

    // El primer usuario del tenant recibe Super Admin; se consume con un dummy.
    User::factory()->create(['email' => 'bootstrap-rrhh@test.local']);

    $this->admin = User::factory()->create();

    foreach ([
        'rrhh.empleados.viewAny',
        'rrhh.empleados.create',
        'rrhh.empleados.edit',
    ] as $permiso) {
        $this->admin->givePermissionTo(
            Permission::firstOrCreate(['name' => $permiso], ['guard_name' => 'web'])
        );
    }
});

function crearEmpleadoRepartidor(User $admin, array $datos = []): array
{
    $payload = array_merge([
        'nombre' => 'Repartidor',
        'apellido' => 'Prueba',
        'email' => 'repartidor.prueba@test.local',
        'estado' => 'activo',
        'crear_usuario' => true,
        'es_repartidor' => true,
    ], $datos);

    test()->actingAs($admin)->post('/empleados', $payload)
        ->assertRedirect(route('empleados.index'));

    $empleado = Empleado::where('email', $payload['email'])->firstOrFail();

    return [$empleado, $empleado->user?->repartidor];
}

test('asigna un vehículo de flota al crear un empleado repartidor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    [$empleado, $repartidor] = crearEmpleadoRepartidor($this->admin, [
        'vehiculo_id' => $vehiculo->id,
    ]);

    expect($repartidor)->not->toBeNull()
        ->and((int) $repartidor->vehiculo_id)->toBe($vehiculo->id)
        ->and($repartidor->usa_vehiculo_personal)->toBeFalse()
        ->and($vehiculo->fresh()->estado)->toBe('en_ruta')
        ->and($empleado->user?->hasRole(Repartidor::defaultRole()))->toBeTrue();
});

test('guarda que el repartidor usará vehículo personal', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    [, $repartidor] = crearEmpleadoRepartidor($this->admin, [
        'email' => 'repartidor.personal@test.local',
        'usa_vehiculo_personal' => true,
        'vehiculo_id' => $vehiculo->id,
    ]);

    expect($repartidor->usa_vehiculo_personal)->toBeTrue()
        ->and($repartidor->vehiculo_id)->toBeNull()
        ->and($vehiculo->fresh()->estado)->toBe('disponible');
});

test('rechaza un vehículo no disponible al crear un repartidor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'mantenimiento',
    ]);

    $this->actingAs($this->admin)->post('/empleados', [
        'nombre' => 'Repartidor',
        'apellido' => 'Sin Flota',
        'email' => 'repartidor.sin.flota@test.local',
        'estado' => 'activo',
        'crear_usuario' => true,
        'es_repartidor' => true,
        'vehiculo_id' => $vehiculo->id,
    ])->assertSessionHasErrors('vehiculo_id');

    expect(Empleado::where('email', 'repartidor.sin.flota@test.local')->exists())->toBeFalse()
        ->and($vehiculo->fresh()->estado)->toBe('mantenimiento');
});

test('al marcar vehículo personal libera el vehículo de flota', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    [$empleado] = crearEmpleadoRepartidor($this->admin, [
        'email' => 'repartidor.cambia@test.local',
        'vehiculo_id' => $vehiculo->id,
    ]);

    expect($vehiculo->fresh()->estado)->toBe('en_ruta');

    $this->actingAs($this->admin)->put("/empleados/{$empleado->id}", [
        'crear_usuario' => true,
        'es_repartidor' => true,
        'usa_vehiculo_personal' => true,
        'vehiculo_id' => null,
    ])->assertRedirect(route('empleados.index'));

    $repartidor = $empleado->user->fresh()->repartidor;

    expect($repartidor->usa_vehiculo_personal)->toBeTrue()
        ->and($repartidor->vehiculo_id)->toBeNull()
        ->and($vehiculo->fresh()->estado)->toBe('disponible');
});

test('el formulario de empleado expone la asignación de vehículo al marcar repartidor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->assertDontSee('Usará vehículo personal')
        ->set('form.es_repartidor', true)
        ->assertSee('Usará vehículo personal')
        ->assertSee('Vehículo de flota')
        ->assertSee($vehiculo->placa)
        ->set('form.vehiculo_id', (string) $vehiculo->id)
        ->set('form.usa_vehiculo_personal', true)
        ->assertSet('form.vehiculo_id', '');
});
