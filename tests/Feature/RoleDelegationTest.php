<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleRegionalSettings;
use App\Http\Middleware\TrackPageViews;
use App\Livewire\Empleados\Index as EmpleadosIndex;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

function roleDelegationUser(array $attributes = []): User
{
    return User::withoutEvents(fn (): User => User::factory()->create(array_merge([
        'has_explicit_role' => true,
    ], $attributes)));
}

function roleDelegationPermission(string $name): Permission
{
    return Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
}

/**
 * @param  list<Permission>  $permissions
 */
function roleDelegationRole(string $name, ?int $ownerId, array $permissions = [], int $level = 4): Role
{
    $role = Role::firstOrCreate(
        ['name' => $name, 'guard_name' => 'web'],
        ['owner_id' => $ownerId, 'level' => $level],
    );
    $role->update(['owner_id' => $ownerId, 'level' => $level]);
    $role->syncPermissions($permissions);

    return $role->fresh('permissions');
}

beforeEach(function () {
    $this->withoutMiddleware([HandleInertiaRequests::class, HandleRegionalSettings::class, TrackPageViews::class]);

    $this->tenantOwner = roleDelegationUser();
    $this->otherTenantOwner = roleDelegationUser();

    $this->viewPermission = roleDelegationPermission('inventario.inventarios.viewAny');
    $this->editPermission = roleDelegationPermission('inventario.inventarios.edit');
    $this->foreignPermission = roleDelegationPermission('operaciones.pedidos.viewAny');
    $this->driverPermission = roleDelegationPermission('delivery.repartidores.viewAny');

    $this->operatorRole = roleDelegationRole(
        'Operador Inventario',
        $this->tenantOwner->id,
        [$this->viewPermission, $this->editPermission],
    );
    $this->operatorRole2 = roleDelegationRole(
        'Operador Inventario Dos',
        $this->tenantOwner->id,
        [$this->viewPermission],
    );
    $this->operationsRole = roleDelegationRole(
        'Jefe Operaciones',
        $this->tenantOwner->id,
        [$this->foreignPermission],
    );
    $this->otherTenantRole = roleDelegationRole(
        'Operador Ajeno',
        $this->otherTenantOwner->id,
        [$this->viewPermission],
    );
    $this->driverRole = roleDelegationRole(
        Repartidor::defaultRole(),
        null,
        [$this->driverPermission],
        level: 3,
    );

    $this->gh = roleDelegationUser([
        'creator_id' => $this->tenantOwner->id,
        'owner_id' => $this->tenantOwner->id,
    ]);
    $this->gh->assignRole(Role::findOrCreate('Usuario', 'web'));
    $this->gh->givePermissionTo([
        roleDelegationPermission('admin.usuarios.viewAny'),
        roleDelegationPermission('admin.usuarios.edit'),
        roleDelegationPermission('admin.roles.custom'),
        roleDelegationPermission('rrhh.empleados.viewAny'),
        roleDelegationPermission('rrhh.empleados.create'),
        roleDelegationPermission('rrhh.empleados.edit'),
        $this->viewPermission,
        $this->editPermission,
    ]);
    $this->gh->refresh();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('GH only sees delegable roles and the employee selector uses the same scope', function () {
    $response = $this->actingAs($this->gh)
        ->withHeader('X-Inertia', 'true')
        ->get(route('usuarios-roles.index'))
        ->assertOk();

    $roles = collect($response->json('props.roles'));
    $visibleNames = $roles->pluck('name')->all();

    expect($visibleNames)
        ->toContain('Operador Inventario', 'Operador Inventario Dos', 'Usuario')
        ->not->toContain('Jefe Operaciones', 'Operador Ajeno', 'Repartidor')
        ->and($roles->firstWhere('name', 'Operador Inventario')['can_edit'])->toBeTrue()
        ->and($roles->firstWhere('name', 'Usuario')['can_edit'])->toBeFalse();

    $permissionNames = collect($response->json('props.permisos'))->pluck('name')->all();

    expect($permissionNames)
        ->toContain('inventario.inventarios.viewAny')
        ->not->toContain('operaciones.pedidos.viewAny', 'admin.roles.custom');

    $this->actingAs($this->gh);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.crear_usuario', true)
        ->assertViewHas('roles', function ($roles): bool {
            $names = $roles->pluck('name')->all();

            expect($names)
                ->toContain('Operador Inventario', 'Operador Inventario Dos')
                ->not->toContain('Jefe Operaciones', 'Operador Ajeno', 'Repartidor', 'Usuario');

            return true;
        });
});

test('GH creates a subset role and assigns it when creating and editing employees', function () {
    $this->actingAs($this->gh)
        ->post(route('usuarios-roles.role.store'), [
            'name' => 'Auxiliar Inventario',
            'permissions' => [$this->viewPermission->id],
        ])
        ->assertRedirect(route('usuarios-roles.index'))
        ->assertSessionHasNoErrors();

    $createdRole = Role::where('name', 'Auxiliar Inventario')->firstOrFail();

    expect((int) $createdRole->owner_id)->toBe($this->gh->getOwnerId())
        ->and($createdRole->hasPermissionTo($this->viewPermission))->toBeTrue()
        ->and($createdRole->hasPermissionTo($this->editPermission))->toBeFalse();

    $this->actingAs($this->gh)
        ->post(route('empleados.store'), [
            'nombre' => 'Ana',
            'apellido' => 'Inventario',
            'email' => 'ana.inventario@test.local',
            'estado' => 'activo',
            'crear_usuario' => true,
            'password' => 'secreto123',
            'rol_id' => $createdRole->id,
            'cargo' => 'cajero',
        ])
        ->assertRedirect(route('empleados.index'))
        ->assertSessionHasNoErrors();

    $createdUser = User::where('email', 'ana.inventario@test.local')->firstOrFail();
    $createdEmployee = Empleado::withoutGlobalScopes()->where('email', 'ana.inventario@test.local')->firstOrFail();

    expect($createdUser->hasRole('Auxiliar Inventario'))->toBeTrue()
        ->and((int) $createdEmployee->user_id)->toBe($createdUser->id);

    $targetUser = roleDelegationUser([
        'creator_id' => $this->gh->id,
        'owner_id' => $this->tenantOwner->id,
    ]);
    $targetUser->assignRole($this->operatorRole);

    $editableEmployee = Empleado::withoutGlobalScopes()->create([
        'user_id' => $targetUser->id,
        'owner_id' => $this->tenantOwner->id,
        'creator_id' => $this->gh->id,
        'nombre' => 'Luis',
        'apellido' => 'Editable',
        'email' => 'luis.editable@test.local',
        'cargo' => 'cajero',
        'estado' => 'activo',
    ]);

    $this->actingAs($this->gh);

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $editableEmployee->id)
        ->set('form.rol_id', $createdRole->id)
        ->call('guardar')
        ->assertHasNoErrors();

    expect($targetUser->fresh()->hasRole('Auxiliar Inventario'))->toBeTrue()
        ->and($targetUser->fresh()->hasRole('Operador Inventario'))->toBeFalse();
});

test('GH cannot create roles with permissions they lack and cannot edit or delete out-of-scope roles', function () {
    $this->actingAs($this->gh)
        ->postJson(route('usuarios-roles.role.store'), [
            'name' => 'Rol Escalado',
            'permissions' => [$this->viewPermission->id, $this->foreignPermission->id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');

    expect(Role::where('name', 'Rol Escalado')->exists())->toBeFalse();

    $this->actingAs($this->gh)
        ->putJson(route('usuarios-roles.role.update', $this->operatorRole), [
            'name' => 'Operador Inventario',
            'permissions' => [$this->viewPermission->id, $this->foreignPermission->id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions');

    expect($this->operatorRole->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['inventario.inventarios.edit', 'inventario.inventarios.viewAny']);

    $this->actingAs($this->gh)
        ->putJson(route('usuarios-roles.role.update', $this->operationsRole), ['name' => 'Hackeado'])
        ->assertForbidden();

    $this->actingAs($this->gh)
        ->deleteJson(route('usuarios-roles.role.destroy', $this->operationsRole))
        ->assertForbidden();

    expect($this->operationsRole->fresh()->name)->toBe('Jefe Operaciones');
});

test('GH cannot assign out-of-scope roles or permissions through role requests or the employee modal', function () {
    $targetUser = roleDelegationUser([
        'creator_id' => $this->gh->id,
        'owner_id' => $this->tenantOwner->id,
    ]);
    $targetUser->assignRole($this->operatorRole);

    $this->actingAs($this->gh)
        ->postJson(route('usuarios-roles.store'), [
            'usuario_id' => $targetUser->id,
            'permiso_id' => $this->foreignPermission->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permiso_id');

    $this->actingAs($this->gh)
        ->postJson(route('usuarios-roles.store'), [
            'usuario_id' => $targetUser->id,
            'rol_id' => $this->operationsRole->id,
        ])
        ->assertForbidden();

    $this->actingAs($this->gh)
        ->postJson(route('usuarios-roles.store'), [
            'usuario_id' => $targetUser->id,
            'rol_id' => $this->otherTenantRole->id,
        ])
        ->assertForbidden();

    $this->actingAs($this->gh)
        ->postJson(route('usuarios-roles.store'), [
            'usuario_id' => $targetUser->id,
            'rol_id' => $this->operatorRole2->id,
        ])
        ->assertOk();

    expect($targetUser->fresh()->hasRole('Operador Inventario Dos'))->toBeTrue();

    $payload = [
        'nombre' => 'Intento',
        'apellido' => 'Escalado',
        'email' => 'intento.escalado@test.local',
        'estado' => 'activo',
        'crear_usuario' => true,
        'password' => 'secreto123',
        'rol_id' => $this->operationsRole->id,
    ];

    $this->actingAs($this->gh)
        ->postJson(route('empleados.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rol_id');

    $this->actingAs($this->gh)
        ->postJson(route('empleados.store'), [
            ...$payload,
            'email' => 'intento.ajeno@test.local',
            'rol_id' => $this->otherTenantRole->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rol_id');

    expect(User::whereIn('email', ['intento.escalado@test.local', 'intento.ajeno@test.local'])->exists())->toBeFalse()
        ->and(Empleado::withoutGlobalScopes()->whereIn('email', ['intento.escalado@test.local', 'intento.ajeno@test.local'])->exists())->toBeFalse();

    $this->actingAs($this->gh);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Livewire')
        ->set('form.apellido', 'Escalado')
        ->set('form.email', 'livewire.escalado@test.local')
        ->set('form.crear_usuario', true)
        ->set('form.rol_id', $this->operationsRole->id)
        ->call('guardar')
        ->assertHasErrors('rol_id');

    expect(User::where('email', 'livewire.escalado@test.local')->exists())->toBeFalse()
        ->and(Empleado::withoutGlobalScopes()->where('email', 'livewire.escalado@test.local')->exists())->toBeFalse();
});

test('GH cannot modify access of an employee account outside its scope but can save labor fields', function () {
    $targetUser = roleDelegationUser([
        'creator_id' => $this->gh->id,
        'owner_id' => $this->tenantOwner->id,
        'password' => Hash::make('clave-original-2026'),
    ]);
    $targetUser->assignRole($this->operationsRole);

    $employee = Empleado::withoutGlobalScopes()->create([
        'user_id' => $targetUser->id,
        'owner_id' => $this->tenantOwner->id,
        'creator_id' => $this->gh->id,
        'nombre' => 'Cuenta',
        'apellido' => 'Protegida',
        'email' => 'cuenta.protegida@test.local',
        'cargo' => 'cajero',
        'departamento' => 'Ventas',
        'estado' => 'activo',
    ]);

    $originalPassword = $targetUser->password;

    $this->actingAs($this->gh)
        ->from(route('empleados.index'))
        ->put(route('empleados.update', $employee), ['rol_id' => $this->operatorRole->id])
        ->assertSessionHasErrors('rol_id');

    $this->actingAs($this->gh)
        ->from(route('empleados.index'))
        ->put(route('empleados.update', $employee), ['password' => 'nueva-clave-2026'])
        ->assertSessionHasErrors('password');

    $this->actingAs($this->gh)
        ->from(route('empleados.index'))
        ->put(route('empleados.update', $employee), ['crear_usuario' => false])
        ->assertSessionHasErrors('crear_usuario');

    $this->actingAs($this->gh)
        ->from(route('empleados.index'))
        ->put(route('empleados.update', $employee), ['es_repartidor' => true])
        ->assertSessionHasErrors('es_repartidor');

    $targetUser->refresh();

    expect($targetUser->hasRole('Jefe Operaciones'))->toBeTrue()
        ->and($targetUser->hasRole('Operador Inventario'))->toBeFalse()
        ->and($targetUser->password)->toBe($originalPassword)
        ->and((int) $employee->fresh()->user_id)->toBe($targetUser->id);

    $this->actingAs($this->gh)
        ->put(route('empleados.update', $employee), [
            'nombre' => 'Cuenta Actualizada',
            'apellido' => 'Protegida',
            'email' => 'cuenta.protegida@test.local',
            'estado' => 'activo',
            'cargo' => 'cajero',
            'departamento' => 'Logística',
            'notas' => 'Solo datos laborales',
            'crear_usuario' => true,
            'rol_id' => $this->operationsRole->id,
            'es_repartidor' => false,
        ])
        ->assertRedirect(route('empleados.index'))
        ->assertSessionHasNoErrors();

    $employee->refresh();
    $targetUser->refresh();

    expect($employee->nombre)->toBe('Cuenta Actualizada')
        ->and($employee->departamento)->toBe('Logística')
        ->and($employee->notas)->toBe('Solo datos laborales')
        ->and($targetUser->hasRole('Jefe Operaciones'))->toBeTrue()
        ->and($targetUser->password)->toBe($originalPassword)
        ->and($employee->user_id)->toBe($targetUser->id);

    $this->actingAs($this->gh);

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $employee->id)
        ->assertSee('rol fuera de tu alcance')
        ->assertSee('Jefe Operaciones')
        ->set('form.departamento', 'Operaciones')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($employee->fresh()->departamento)->toBe('Operaciones');

    Livewire::test(EmpleadosIndex::class)
        ->call('editar', $employee->id)
        ->set('form.password', 'intento-cambio-2026')
        ->call('guardar')
        ->assertHasErrors('password');

    expect($targetUser->fresh()->password)->toBe($originalPassword);
});

test('GH cannot enable driver access without the driver role permissions', function () {
    $payload = [
        'nombre' => 'Repartidor',
        'apellido' => 'No Autorizado',
        'email' => 'repartidor.no.autorizado@test.local',
        'estado' => 'activo',
        'crear_usuario' => true,
        'es_repartidor' => true,
        'password' => 'secreto123',
    ];

    $this->actingAs($this->gh)
        ->postJson(route('empleados.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('es_repartidor');

    $this->actingAs($this->gh);

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Repartidor')
        ->set('form.apellido', 'Livewire')
        ->set('form.email', 'repartidor.livewire@test.local')
        ->set('form.crear_usuario', true)
        ->assertViewHas('roles', function ($roles): bool {
            return ! $roles->pluck('name')->contains(Repartidor::defaultRole());
        })
        ->set('form.rol_id', (string) $this->driverRole->id)
        ->call('guardar')
        ->assertHasErrors('rol_id');

    expect(User::whereIn('email', ['repartidor.no.autorizado@test.local', 'repartidor.livewire@test.local'])->exists())->toBeFalse();

    $this->gh->givePermissionTo($this->driverPermission);
    $this->gh->refresh();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->gh->refresh())
        ->post(route('empleados.store'), [
            ...$payload,
            'email' => 'repartidor.autorizado@test.local',
        ])
        ->assertRedirect(route('empleados.index'))
        ->assertSessionHasNoErrors();

    $user = User::where('email', 'repartidor.autorizado@test.local')->firstOrFail();
    $employee = Empleado::withoutGlobalScopes()->where('email', 'repartidor.autorizado@test.local')->firstOrFail();

    expect($user->hasRole(Repartidor::defaultRole()))->toBeTrue()
        ->and((int) $employee->user_id)->toBe($user->id)
        ->and(Repartidor::withoutGlobalScopes()->where('user_id', $user->id)->exists())->toBeTrue();

    Livewire::test(EmpleadosIndex::class)
        ->call('nuevo')
        ->set('form.nombre', 'Repartidor')
        ->set('form.apellido', 'Livewire Autorizado')
        ->set('form.email', 'repartidor.livewire.autorizado@test.local')
        ->set('form.estado', 'activo')
        ->set('form.crear_usuario', true)
        ->assertViewHas('roles', fn ($roles): bool => $roles->pluck('name')->contains(Repartidor::defaultRole()))
        ->set('form.rol_id', (string) $this->driverRole->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $livewireUser = User::where('email', 'repartidor.livewire.autorizado@test.local')->firstOrFail();

    expect($livewireUser->hasRole(Repartidor::defaultRole()))->toBeTrue()
        ->and(Repartidor::withoutGlobalScopes()->where('user_id', $livewireUser->id)->exists())->toBeTrue();
});

test('Master and Super Admin have full role and employee delegation access', function (string $privilegedRoleName) {
    $actor = roleDelegationUser();
    $privilegedRole = Role::firstOrCreate(
        ['name' => $privilegedRoleName, 'guard_name' => 'web'],
        ['owner_id' => null, 'level' => $privilegedRoleName === 'Master' ? 0 : 1],
    );
    $privilegedRole->update(['owner_id' => null, 'level' => $privilegedRoleName === 'Master' ? 0 : 1]);
    $actor->assignRole($privilegedRole);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $response = $this->actingAs($actor)
        ->withHeader('X-Inertia', 'true')
        ->get(route('usuarios-roles.index'))
        ->assertOk();

    $roleNames = collect($response->json('props.roles'))->pluck('name')->all();

    expect($roleNames)
        ->toContain('Operador Inventario', 'Jefe Operaciones', 'Operador Ajeno')
        ->and($response->json('props.has_full_role_access'))->toBeTrue();

    $this->actingAs($actor)
        ->post(route('usuarios-roles.role.store'), [
            'name' => 'Rol Global '.$privilegedRoleName,
            'permissions' => [$this->foreignPermission->id],
        ])
        ->assertRedirect(route('usuarios-roles.index'))
        ->assertSessionHasNoErrors();

    $globalRole = Role::where('name', 'Rol Global '.$privilegedRoleName)->firstOrFail();

    expect($globalRole->owner_id)->toBeNull()
        ->and($globalRole->hasPermissionTo($this->foreignPermission))->toBeTrue();

    $this->actingAs($actor)
        ->put(route('usuarios-roles.role.update', $this->operationsRole), [
            'name' => 'Jefe Operaciones Editado '.$privilegedRoleName,
            'permissions' => [$this->foreignPermission->id, $this->viewPermission->id],
        ])
        ->assertRedirect(route('usuarios-roles.index'))
        ->assertSessionHasNoErrors();

    expect($this->operationsRole->fresh()->hasPermissionTo($this->viewPermission))->toBeTrue();

    $this->actingAs($actor)
        ->post(route('empleados.store'), [
            'nombre' => 'Empleado',
            'apellido' => $privilegedRoleName,
            'email' => 'empleado.privilegiado.'.str($privilegedRoleName)->slug().'@test.local',
            'estado' => 'activo',
            'crear_usuario' => true,
            'password' => 'secreto123',
            'rol_id' => $this->operationsRole->id,
            'cargo' => 'cajero',
        ])
        ->assertRedirect(route('empleados.index'))
        ->assertSessionHasNoErrors();

    $createdUser = User::where('email', 'empleado.privilegiado.'.str($privilegedRoleName)->slug().'@test.local')->firstOrFail();

    expect($createdUser->hasRole('Jefe Operaciones Editado '.$privilegedRoleName))->toBeTrue();
})->with(['Master', 'Super Admin']);
