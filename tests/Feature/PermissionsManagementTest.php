<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('a user with read access cannot manage global permissions', function (string $method, string $action) {
    User::factory()->create();
    $actor = User::factory()->create();
    $actor->syncRoles([]);
    $actor->givePermissionTo(Permission::findOrCreate('admin.usuarios.viewAny'));
    $permission = Permission::findOrCreate('test.global.view');

    $this->actingAs($actor)
        ->json($method, route('usuarios-roles.permission.'.$action, $permission), ['name' => 'test.global.edit'])
        ->assertForbidden();

    expect($permission->fresh()->name)->toBe('test.global.view');
})->with([['PUT', 'update'], ['DELETE', 'destroy']]);

test('administrator delegation excludes platform permissions', function () {
    User::factory()->create();
    $actor = User::factory()->create();
    $actor->syncRoles([Role::findOrCreate('Administrador')]);
    $actor->roles()->first()->update(['level' => 2]);
    $actor->givePermissionTo([
        Permission::findOrCreate('admin.usuarios.viewAny'),
        Permission::findOrCreate('admin.usuarios.edit'),
    ]);
    $target = User::factory()->create(['owner_id' => $actor->id, 'creator_id' => $actor->id]);
    $target->syncRoles([Role::findOrCreate('Usuario')]);
    $target->roles()->first()->update(['level' => 3]);

    $permission = Permission::findOrCreate('admin.web-settings.edit');
    $actor->givePermissionTo($permission);

    $this->actingAs($actor)->postJson(route('usuarios-roles.store'), [
        'usuario_id' => $target->id,
        'permiso_id' => $permission->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('permiso_id');

    expect($target->fresh()->hasDirectPermission($permission))->toBeFalse();
});

test('a non Master cannot reset a superior password within the same business', function () {
    User::factory()->create();
    $superior = User::factory()->create();
    $role = Role::findOrCreate('Administrador');
    $role->update(['level' => 2]);
    $superior->syncRoles([$role]);

    $actor = User::factory()->create(['owner_id' => $superior->id, 'creator_id' => $superior->id]);
    $role = Role::findOrCreate('Usuario');
    $role->update(['level' => 3]);
    $actor->syncRoles([$role]);
    $actor->givePermissionTo([
        Permission::findOrCreate('admin.usuarios.viewAny'),
        Permission::findOrCreate('admin.usuarios.edit'),
    ]);

    $this->actingAs($actor)->postJson(route('usuarios-roles.user.reset-password', $superior), [
        'password' => 'Una-clave-nueva-2026',
        'password_confirmation' => 'Una-clave-nueva-2026',
    ])->assertForbidden();

    expect($superior->fresh()->password)->toBe($superior->password);
});

test('the data migration revokes administrative permissions from Usuario', function () {
    $defaultRole = Role::findOrCreate('Usuario');
    $otherRole = Role::findOrCreate('Empleado');
    $adminPermission = Permission::findOrCreate('admin.usuarios.viewAny');
    $ordinaryPermission = Permission::findOrCreate('ver dashboard');
    $defaultRole->givePermissionTo([$adminPermission, $ordinaryPermission]);
    $otherRole->givePermissionTo($adminPermission);

    $migration = require database_path('migrations/2026_12_09_101615_remove_admin_permissions_from_usuario_role.php');
    $migration->up();

    expect($defaultRole->fresh()->hasPermissionTo($adminPermission))->toBeFalse()
        ->and($defaultRole->fresh()->hasPermissionTo($ordinaryPermission))->toBeTrue()
        ->and($otherRole->fresh()->hasPermissionTo($adminPermission))->toBeTrue();
});
