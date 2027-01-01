<?php

use App\Exports\EmpleadosExport;
use App\Imports\EmpleadosImport;
use App\Livewire\Empleados\Index as EmpleadosIndex;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

test('el formulario de empleado expone la asignación de vehículo al seleccionar el rol repartidor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);
    $rolRepartidor = Role::where('name', Repartidor::defaultRole())->firstOrFail();

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->assertDontSee('Usará vehículo personal')
        ->set('form.cargo', 'Repartidor')
        ->assertDontSee('Usará vehículo personal')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rolRepartidor->id)
        ->assertSee('Usará vehículo personal')
        ->assertSee('Vehículo de flota')
        ->assertSee($vehiculo->placa)
        ->set('form.vehiculo_id', (string) $vehiculo->id)
        ->set('form.usa_vehiculo_personal', true)
        ->assertSet('form.vehiculo_id', '');
});

test('seleccionar el rol repartidor en Livewire crea el perfil de repartidor', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);
    $rolRepartidor = Role::where('name', Repartidor::defaultRole())->firstOrFail();

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Repartidor')
        ->set('form.apellido', 'Livewire')
        ->set('form.email', 'repartidor.livewire.rol@test.local')
        ->set('form.estado', 'activo')
        ->set('form.cargo', 'Repartidor')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rolRepartidor->id)
        ->set('form.vehiculo_id', (string) $vehiculo->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado = Empleado::where('email', 'repartidor.livewire.rol@test.local')->firstOrFail();
    $usuario = $empleado->user;

    expect($usuario)->not->toBeNull()
        ->and($usuario->hasRole(Repartidor::defaultRole()))->toBeTrue()
        ->and($usuario->job)->toBe('Repartidor')
        ->and($usuario->repartidor)->not->toBeNull()
        ->and((int) $usuario->repartidor->vehiculo_id)->toBe($vehiculo->id)
        ->and($vehiculo->fresh()->estado)->toBe('en_ruta');
});

test('asignar el cargo repartidor sin rol no crea acceso de repartidor', function () {
    $rolCajero = Role::create([
        'name' => 'Cajero Turno Tarde',
        'guard_name' => 'web',
        'owner_id' => $this->admin->getOwnerId(),
        'level' => 4,
    ]);

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Solo')
        ->set('form.apellido', 'Cargo')
        ->set('form.email', 'solo.cargo@test.local')
        ->set('form.estado', 'activo')
        ->set('form.cargo', 'Repartidor')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rolCajero->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado = Empleado::where('email', 'solo.cargo@test.local')->firstOrFail();
    $usuario = $empleado->user;

    expect($empleado->cargo)->toBe('Repartidor')
        ->and($usuario->job)->toBe('Repartidor')
        ->and($usuario->hasRole(Repartidor::defaultRole()))->toBeFalse()
        ->and($usuario->hasRole($rolCajero->name))->toBeTrue()
        ->and($usuario->repartidor)->toBeNull();
});

test('crea repartidor con vehículo personal, fotos y capacidad de pedidos', function () {
    Storage::fake('public');
    $foto = UploadedFile::fake()->image('moto.jpg');

    [, $repartidor] = crearEmpleadoRepartidor($this->admin, [
        'email' => 'repartidor.vehiculo.personal@test.local',
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'moto',
        'vehiculo_marca' => 'Honda',
        'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022,
        'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'ab123cd',
        'vehiculo_capacidad_carga' => 45.5,
        'capacidad_max' => 3,
        'fotos_vehiculo' => [$foto],
    ]);

    $repartidor->refresh();
    $fotos = $repartidor->vehiculo_fotos ?? [];

    expect($repartidor->usa_vehiculo_personal)->toBeTrue()
        ->and($repartidor->vehiculo_tipo)->toBe('moto')
        ->and($repartidor->vehiculo_marca)->toBe('Honda')
        ->and($repartidor->vehiculo_modelo)->toBe('CB 190')
        ->and($repartidor->vehiculo_anio)->toBe(2022)
        ->and($repartidor->vehiculo_color)->toBe('Rojo')
        ->and($repartidor->vehiculo_patente)->toBe('AB123CD')
        ->and((float) $repartidor->vehiculo_capacidad_carga)->toBe(45.5)
        ->and($repartidor->capacidad_max)->toBe(3)
        ->and($fotos)->toHaveCount(1);

    Storage::disk('public')->assertExists($fotos[0]);
});

test('el formulario Livewire gestiona vehículo personal, fotos y capacidad', function () {
    Storage::fake('public');
    $rolRepartidor = Role::where('name', Repartidor::defaultRole())->firstOrFail();
    $fotoInicial = UploadedFile::fake()->image('inicial.jpg');

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Moto')
        ->set('form.apellido', 'Personal')
        ->set('form.email', 'moto.personal.livewire@test.local')
        ->set('form.estado', 'activo')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rolRepartidor->id)
        ->assertDontSee('Tipo de vehículo')
        ->set('form.usa_vehiculo_personal', true)
        ->assertSee('Tipo de vehículo')
        ->assertSee('Fotos del vehículo')
        ->set('form.vehiculo_tipo', 'auto')
        ->set('form.vehiculo_marca', 'Toyota')
        ->set('form.vehiculo_modelo', 'Yaris')
        ->set('form.vehiculo_anio', '2021')
        ->set('form.vehiculo_color', 'Gris')
        ->set('form.vehiculo_patente', 'xy987zw')
        ->set('form.vehiculo_capacidad_carga', '120')
        ->set('form.capacidad_max', '2')
        ->set('fotosVehiculo', [$fotoInicial])
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado = Empleado::where('email', 'moto.personal.livewire@test.local')->firstOrFail();
    $repartidor = $empleado->user->fresh()->repartidor;
    $rutaInicial = ($repartidor->vehiculo_fotos ?? [])[0] ?? null;

    expect($repartidor->vehiculo_tipo)->toBe('auto')
        ->and($repartidor->vehiculo_marca)->toBe('Toyota')
        ->and($repartidor->vehiculo_patente)->toBe('XY987ZW')
        ->and((float) $repartidor->vehiculo_capacidad_carga)->toBe(120.0)
        ->and($repartidor->capacidad_max)->toBe(2)
        ->and($rutaInicial)->not->toBeNull();

    Storage::disk('public')->assertExists($rutaInicial);

    Livewire::test(EmpleadosIndex::class)
        ->call('ver', $empleado->id)
        ->assertSee('Vehículo personal')
        ->assertSee('Toyota')
        ->assertSee('XY987ZW')
        ->assertSee('120 kg')
        ->assertSee('Capacidad de pedidos');

    $fotoNueva = UploadedFile::fake()->image('nueva.jpg');

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $empleado->id)
        ->assertSet('form.vehiculo_marca', 'Toyota')
        ->assertSet('fotosVehiculoExistentes', [$rutaInicial])
        ->set('form.vehiculo_marca', 'Nissan')
        ->set('form.capacidad_max', '4')
        ->call('quitarFotoVehiculo', 0)
        ->set('fotosVehiculo', [$fotoNueva])
        ->call('guardar')
        ->assertHasNoErrors();

    $repartidor->refresh();
    $fotosFinales = $repartidor->vehiculo_fotos ?? [];

    expect($repartidor->vehiculo_marca)->toBe('Nissan')
        ->and($repartidor->capacidad_max)->toBe(4)
        ->and($fotosFinales)->toHaveCount(1)
        ->and($fotosFinales[0])->not->toBe($rutaInicial);

    Storage::disk('public')->assertMissing($rutaInicial);
    Storage::disk('public')->assertExists($fotosFinales[0]);
});

test('valida datos del vehículo personal y sus fotos', function () {
    Storage::fake('public');
    $archivoInvalido = UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf');

    $this->actingAs($this->admin)->post('/empleados', [
        'nombre' => 'Inválido',
        'apellido' => 'Vehículo',
        'email' => 'invalido.vehiculo@test.local',
        'estado' => 'activo',
        'crear_usuario' => true,
        'es_repartidor' => true,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'nave',
        'vehiculo_anio' => 1900,
        'capacidad_max' => 0,
        'fotos_vehiculo' => [$archivoInvalido],
    ])->assertSessionHasErrors([
        'vehiculo_tipo',
        'vehiculo_anio',
        'capacidad_max',
        'fotos_vehiculo.0',
    ]);

    expect(Empleado::where('email', 'invalido.vehiculo@test.local')->exists())->toBeFalse();
});

test('cambiar de vehículo personal a flota limpia los datos y fotos del vehículo personal', function () {
    Storage::fake('public');
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);
    $foto = UploadedFile::fake()->image('auto.jpg');

    [$empleado, $repartidor] = crearEmpleadoRepartidor($this->admin, [
        'email' => 'repartidor.cambia.flota@test.local',
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'auto',
        'vehiculo_marca' => 'Kia',
        'vehiculo_patente' => 'FLOTA1',
        'fotos_vehiculo' => [$foto],
    ]);
    $rutaFoto = ($repartidor->fresh()->vehiculo_fotos ?? [])[0] ?? null;

    expect($rutaFoto)->not->toBeNull();
    Storage::disk('public')->assertExists($rutaFoto);

    $this->actingAs($this->admin)->put("/empleados/{$empleado->id}", [
        'crear_usuario' => true,
        'es_repartidor' => true,
        'usa_vehiculo_personal' => false,
        'vehiculo_id' => $vehiculo->id,
    ])->assertRedirect(route('empleados.index'));

    $repartidor->refresh();

    expect($repartidor->usa_vehiculo_personal)->toBeFalse()
        ->and((int) $repartidor->vehiculo_id)->toBe($vehiculo->id)
        ->and($repartidor->vehiculo_tipo)->toBeNull()
        ->and($repartidor->vehiculo_marca)->toBeNull()
        ->and($repartidor->vehiculo_patente)->toBeNull()
        ->and($repartidor->vehiculo_fotos)->toBe([])
        ->and($vehiculo->fresh()->estado)->toBe('en_ruta');

    Storage::disk('public')->assertMissing($rutaFoto);
});

test('la exportación e importación de empleados incluyen vehículo personal y capacidad', function () {
    Storage::fake('public');
    $this->actingAs($this->admin);

    $ownerId = $this->admin->getOwnerId();
    $fotoVieja = 'repartidores/'.$ownerId.'/vehiculo/vieja.jpg';
    Storage::disk('public')->put($fotoVieja, 'contenido');

    $usuario = User::factory()->create([
        'creator_id' => $this->admin->id,
        'owner_id' => $ownerId,
        'email' => 'repartidor.export@test.local',
    ]);
    $repartidor = Repartidor::factory()->create([
        'owner_id' => $ownerId,
        'user_id' => $usuario->id,
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'moto',
        'vehiculo_marca' => 'Honda',
        'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022,
        'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'AB123CD',
        'vehiculo_capacidad_carga' => 45.5,
        'vehiculo_fotos' => [$fotoVieja],
        'capacidad_max' => 3,
    ]);
    $empleado = Empleado::factory()->create([
        'owner_id' => $ownerId,
        'creator_id' => $ownerId,
        'user_id' => $usuario->id,
        'nombre' => 'Repartidor',
        'apellido' => 'Exportado',
        'email' => 'repartidor.export@test.local',
    ]);

    $export = new EmpleadosExport;

    expect($export->headings())
        ->toContain('Usa Vehiculo Personal', 'Capacidad Max', 'Vehiculo Tipo', 'Vehiculo Marca', 'Vehiculo Fotos')
        ->and($export->map($empleado))
        ->toContain('1', 3, 'Honda', 'AB123CD', '45.50', json_encode([$fotoVieja]));

    $fotoNueva = 'repartidores/'.$ownerId.'/vehiculo/nueva.jpg';
    Storage::disk('public')->put($fotoNueva, 'contenido');

    (new EmpleadosImport)->collection(collect([[
        'nombre' => 'Repartidor',
        'apellido' => 'Exportado',
        'email' => 'repartidor.export@test.local',
        'usa_vehiculo_personal' => '1',
        'capacidad_max_pedidos' => 4,
        'vehiculo_tipo' => 'camioneta',
        'vehiculo_marca' => 'Nissan',
        'vehiculo_modelo' => 'NP300',
        'vehiculo_anio' => 2023,
        'vehiculo_color' => 'Blanco',
        'vehiculo_patente' => 'nueva99',
        'vehiculo_capacidad_carga' => 800,
        'vehiculo_fotos' => json_encode([$fotoNueva]),
    ]]));

    $repartidor->refresh();

    expect($repartidor->usa_vehiculo_personal)->toBeTrue()
        ->and($repartidor->vehiculo_tipo)->toBe('camioneta')
        ->and($repartidor->vehiculo_marca)->toBe('Nissan')
        ->and($repartidor->vehiculo_modelo)->toBe('NP300')
        ->and($repartidor->vehiculo_anio)->toBe(2023)
        ->and($repartidor->vehiculo_color)->toBe('Blanco')
        ->and($repartidor->vehiculo_patente)->toBe('NUEVA99')
        ->and((float) $repartidor->vehiculo_capacidad_carga)->toBe(800.0)
        ->and($repartidor->capacidad_max)->toBe(4)
        ->and($repartidor->vehiculo_fotos)->toBe([$fotoNueva]);

    Storage::disk('public')->assertMissing($fotoVieja);
    Storage::disk('public')->assertExists($fotoNueva);

    (new EmpleadosImport)->collection(collect([[
        'nombre' => 'Repartidor',
        'apellido' => 'Exportado',
        'email' => 'repartidor.export@test.local',
        'capacidad_max' => 6,
    ]]));

    $repartidor->refresh();

    expect($repartidor->vehiculo_tipo)->toBe('camioneta')
        ->and($repartidor->vehiculo_patente)->toBe('NUEVA99')
        ->and($repartidor->capacidad_max)->toBe(6)
        ->and($repartidor->vehiculo_fotos)->toBe([$fotoNueva]);

    Storage::disk('public')->assertExists($fotoNueva);

    (new EmpleadosImport)->collection(collect([[
        'nombre' => 'Repartidor',
        'apellido' => 'Exportado',
        'email' => 'repartidor.export@test.local',
        'usa_vehiculo_personal' => '0',
        'capacidad_max' => 5,
    ]]));

    $repartidor->refresh();

    expect($repartidor->usa_vehiculo_personal)->toBeFalse()
        ->and($repartidor->vehiculo_tipo)->toBeNull()
        ->and($repartidor->vehiculo_marca)->toBeNull()
        ->and($repartidor->vehiculo_patente)->toBeNull()
        ->and($repartidor->vehiculo_fotos)->toBe([])
        ->and($repartidor->capacidad_max)->toBe(5);

    Storage::disk('public')->assertMissing($fotoNueva);
});

test('cambiar de rol repartidor a otro rol desactiva el perfil de repartidor y libera el vehículo', function () {
    $vehiculo = Vehiculo::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'estado' => 'disponible',
    ]);

    [$empleado] = crearEmpleadoRepartidor($this->admin, [
        'email' => 'repartidor.cambia.rol@test.local',
        'vehiculo_id' => $vehiculo->id,
    ]);

    $rolVentas = Role::create([
        'name' => 'Ventas Mostrador',
        'guard_name' => 'web',
        'owner_id' => $this->admin->getOwnerId(),
        'level' => 4,
    ]);

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $empleado->id)
        ->set('form.rol_id', (string) $rolVentas->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado->refresh();
    $usuario = $empleado->user->fresh();

    expect($usuario->hasRole($rolVentas->name))->toBeTrue()
        ->and($usuario->hasRole(Repartidor::defaultRole()))->toBeFalse()
        ->and($usuario->repartidor->estado)->toBe('offline')
        ->and($usuario->repartidor->is_online)->toBeFalse()
        ->and($usuario->repartidor->vehiculo_id)->toBeNull()
        ->and($vehiculo->fresh()->estado)->toBe('disponible');
});
