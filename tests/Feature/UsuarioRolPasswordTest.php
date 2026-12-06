<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    User::factory()->create();
    $role = Role::findOrCreate('Master');
    $role->update(['level' => 0]);

    $this->master = User::factory()->create();
    $this->master->assignRole($role);
    $this->target = User::factory()->create([
        'owner_id' => User::factory()->create()->id,
        'password' => Hash::make('Anterior-2026!'),
    ]);
});

test('master can change a user password directly from the administration panel', function () {
    $this->actingAs($this->master)
        ->post(route('usuarios-roles.user.reset-password', $this->target), [
            'password' => 'Nueva-Clave-2026!',
            'password_confirmation' => 'Nueva-Clave-2026!',
        ])
        ->assertRedirect(route('usuarios-roles.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $password = $this->target->fresh()->password;
    expect(Hash::check('Nueva-Clave-2026!', $password))->toBeTrue()
        ->and(Hash::check('Anterior-2026!', $password))->toBeFalse();
});

test('a mismatched password confirmation leaves the user password intact', function () {
    $this->actingAs($this->master)
        ->from(route('usuarios-roles.index'))
        ->post(route('usuarios-roles.user.reset-password', $this->target), [
            'password' => 'Nueva-Clave-2026!',
            'password_confirmation' => 'Otra-Clave-2026!',
        ])
        ->assertRedirect(route('usuarios-roles.index'))
        ->assertSessionHasErrors('password');

    expect($this->target->fresh()->password)->toBe($this->target->password);
});

test('a user with module access cannot change a password from another business', function () {
    $operator = User::factory()->create();
    $operator->syncRoles([]);
    $operator->givePermissionTo(Permission::findOrCreate('admin.usuarios.viewAny'));

    $this->actingAs($operator)
        ->post(route('usuarios-roles.user.reset-password', $this->target), [
            'password' => 'Nueva-Clave-2026!',
            'password_confirmation' => 'Nueva-Clave-2026!',
        ])
        ->assertForbidden();

    expect($this->target->fresh()->password)->toBe($this->target->password);
});
