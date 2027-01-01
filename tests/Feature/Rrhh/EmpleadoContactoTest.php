<?php

use App\Exports\EmpleadosExport;
use App\Imports\EmpleadosImport;
use App\Livewire\Empleados\Index as EmpleadosIndex;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Models\Role;
use App\Models\User;
use App\Support\LatamCountries;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);

    Role::firstOrCreate(['name' => Repartidor::defaultRole(), 'guard_name' => 'web']);

    // El primer usuario recibe Super Admin; se consume con un dummy.
    User::factory()->create(['email' => 'bootstrap-contacto@test.local']);

    $this->admin = User::factory()->create([
        'email' => 'admin.contacto@test.local',
        'country' => 'PE',
    ]);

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

function rolContactoPrueba(User $admin, string $name = 'Operador Contacto'): Role
{
    return Role::create([
        'name' => $name,
        'guard_name' => 'web',
        'owner_id' => $admin->getOwnerId(),
        'level' => 4,
    ]);
}

test('el catálogo incluye la mayoría de países de Latinoamérica', function () {
    expect(LatamCountries::codes())
        ->toContain('AR', 'BO', 'BR', 'CL', 'CO', 'CR', 'CU', 'EC', 'SV', 'GT', 'HN', 'MX', 'NI', 'PA', 'PY', 'PE', 'DO', 'UY', 'VE')
        ->toHaveCount(19);
});

test('crea empleado con nacionalidad y teléfono internacional desde Livewire', function () {
    $rol = rolContactoPrueba($this->admin);

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->assertSet('form.nacionalidad_codigo', 'PE')
        ->assertSet('form.telefono_pais', 'PE')
        ->assertSee('Argentina')
        ->assertSee('Perú')
        ->set('form.nombre', 'Ana')
        ->set('form.apellido', 'Contacto')
        ->set('form.email', 'ana.contacto@test.local')
        ->set('form.estado', 'activo')
        ->set('form.nacionalidad_codigo', 'CO')
        ->set('form.telefono_pais', 'PE')
        ->set('form.telefono_numero', '987 654 321')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rol->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado = Empleado::where('email', 'ana.contacto@test.local')->firstOrFail();

    expect($empleado->nacionalidad_codigo)->toBe('CO')
        ->and($empleado->nacionalidad)->toBe('Colombiana')
        ->and($empleado->telefono_pais)->toBe('PE')
        ->and($empleado->telefono_numero)->toBe('987654321')
        ->and($empleado->telefono)->toBe('+51987654321')
        ->and($empleado->user)->not->toBeNull()
        ->and($empleado->user->telefono)->toBe('+51987654321');
});

test('valida la longitud del número local según el país seleccionado', function () {
    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Largo')
        ->set('form.apellido', 'Invalido')
        ->set('form.email', 'largo.invalido@test.local')
        ->set('form.estado', 'activo')
        ->set('form.telefono_pais', 'CO')
        ->set('form.telefono_numero', '300123456')
        ->call('guardar')
        ->assertHasErrors('telefono_numero');

    expect(Empleado::where('email', 'largo.invalido@test.local')->exists())->toBeFalse();
});

test('acepta el formato antiguo de teléfono y nacionalidad al crear empleado', function () {
    $this->actingAs($this->admin)
        ->post('/empleados', [
            'nombre' => 'Legacy',
            'apellido' => 'Telefono',
            'email' => 'legacy.telefono@test.local',
            'estado' => 'activo',
            'telefono' => '+56 9 1234 5678',
            'nacionalidad' => 'Chilena',
        ])
        ->assertRedirect(route('empleados.index'));

    $empleado = Empleado::where('email', 'legacy.telefono@test.local')->firstOrFail();

    expect($empleado->nacionalidad_codigo)->toBe('CL')
        ->and($empleado->nacionalidad)->toBe('Chilena')
        ->and($empleado->telefono_pais)->toBe('CL')
        ->and($empleado->telefono_numero)->toBe('912345678')
        ->and($empleado->telefono)->toBe('+56912345678');
});

test('al editar sincroniza el teléfono del usuario vinculado y precarga formato antiguo', function () {
    $rol = rolContactoPrueba($this->admin, 'Operador Edición');

    $this->actingAs($this->admin);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Usuario')
        ->set('form.apellido', 'Telefono')
        ->set('form.email', 'usuario.telefono@test.local')
        ->set('form.estado', 'activo')
        ->set('form.telefono_pais', 'CL')
        ->set('form.telefono_numero', '912345678')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', (string) $rol->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado = Empleado::where('email', 'usuario.telefono@test.local')->firstOrFail();

    expect($empleado->user->telefono)->toBe('+56912345678');

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $empleado->id)
        ->assertSet('form.telefono_pais', 'CL')
        ->assertSet('form.telefono_numero', '912345678')
        ->set('form.telefono_pais', 'MX')
        ->set('form.telefono_numero', '55 1234 5678')
        ->call('guardar')
        ->assertHasNoErrors();

    $empleado->refresh();
    $usuario = $empleado->user->fresh();

    expect($empleado->telefono_pais)->toBe('MX')
        ->and($empleado->telefono_numero)->toBe('5512345678')
        ->and($empleado->telefono)->toBe('+525512345678')
        ->and($usuario->telefono)->toBe('+525512345678');

    $legacy = Empleado::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'creator_id' => $this->admin->id,
        'user_id' => null,
        'email' => 'legacy.prefill@test.local',
        'telefono' => '+56 9 1111 2222',
        'nacionalidad' => 'Chilena',
    ]);

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $legacy->id)
        ->assertSet('form.telefono_pais', 'CL')
        ->assertSet('form.telefono_numero', '911112222')
        ->assertSet('form.nacionalidad_codigo', 'CL');
});

test('al actualizar por endpoint sincroniza el teléfono del usuario aunque no se envíe crear_usuario', function () {
    $usuario = User::factory()->create([
        'email' => 'vinculado.endpoint@test.local',
        'telefono' => '+56 9 0000 0000',
    ]);
    $empleado = Empleado::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'creator_id' => $this->admin->id,
        'user_id' => $usuario->id,
        'email' => $usuario->email,
        'telefono' => '+56 9 0000 0000',
        'telefono_pais' => 'CL',
        'telefono_numero' => '900000000',
    ]);

    $this->actingAs($this->admin)
        ->put("/empleados/{$empleado->id}", [
            'nombre' => $empleado->nombre,
            'apellido' => $empleado->apellido,
            'email' => $empleado->email,
            'telefono' => '+56 9 7777 8888',
        ])
        ->assertRedirect(route('empleados.index'));

    $empleado->refresh();

    expect($usuario->fresh()->telefono)->toBe('+56977778888')
        ->and($empleado->telefono)->toBe('+56977778888')
        ->and($empleado->telefono_pais)->toBe('CL')
        ->and($empleado->telefono_numero)->toBe('977778888');
});

test('importa empleados con formato antiguo y con país y número separados', function () {
    $this->actingAs($this->admin);

    (new EmpleadosImport)->collection(collect([
        [
            'nombre' => 'Importado',
            'apellido' => 'Antiguo',
            'email' => 'importado.antiguo@test.local',
            'telefono' => '+56 9 8765 4321',
            'nacionalidad' => 'Chilena',
        ],
        [
            'nombre' => 'Importado',
            'apellido' => 'Nuevo',
            'email' => 'importado.nuevo@test.local',
            'telefono' => '+56 9 0000 0000',
            'telefono_pais' => 'PE',
            'telefono_numero' => '912 345 678',
            'nacionalidad' => 'Chilena',
            'nacionalidad_codigo' => 'PE',
        ],
    ]));

    $antiguo = Empleado::where('email', 'importado.antiguo@test.local')->firstOrFail();
    $nuevo = Empleado::where('email', 'importado.nuevo@test.local')->firstOrFail();

    expect($antiguo->nacionalidad_codigo)->toBe('CL')
        ->and($antiguo->telefono_pais)->toBe('CL')
        ->and($antiguo->telefono_numero)->toBe('987654321')
        ->and($antiguo->telefono)->toBe('+56987654321')
        ->and($nuevo->nacionalidad_codigo)->toBe('PE')
        ->and($nuevo->nacionalidad)->toBe('Peruana')
        ->and($nuevo->telefono_pais)->toBe('PE')
        ->and($nuevo->telefono_numero)->toBe('912345678')
        ->and($nuevo->telefono)->toBe('+51912345678');
});

test('la exportación incluye país y número local del teléfono', function () {
    $this->actingAs($this->admin);

    $empleado = Empleado::factory()->create([
        'owner_id' => $this->admin->getOwnerId(),
        'creator_id' => $this->admin->id,
        'nacionalidad_codigo' => 'PE',
        'nacionalidad' => 'Peruana',
        'telefono_pais' => 'PE',
        'telefono_numero' => '912345678',
        'telefono' => '+51912345678',
    ]);

    $export = new EmpleadosExport;

    expect($export->headings())
        ->toContain('Nacionalidad Codigo', 'Telefono Pais', 'Telefono Numero')
        ->and($export->map($empleado))
        ->toContain('+51912345678', 'PE', '912345678');
});
