<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** @var list<string> */
    private const PERMISSIONS = [
        'libro-diario.movimientos.viewAny',
        'libro-diario.movimientos.view',
        'libro-diario.movimientos.create',
        'libro-diario.movimientos.edit',
        'libro-diario.movimientos.delete',
        'libro-diario.movimientos.export',
        'libro-diario.metas.viewAny',
        'libro-diario.metas.view',
        'libro-diario.metas.create',
        'libro-diario.metas.edit',
        'libro-diario.metas.delete',
        'libro-diario.aportes.create',
        'libro-diario.aportes.delete',
        'libro-diario.reportes.viewAny',
        'libro-diario.consejos.viewAny',
    ];

    /** @var list<string> */
    private const ROLES = ['Master', 'Super Admin', 'Administrador', 'Usuario'];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $guardName = (string) config('auth.defaults.guard', 'web');

        $permissions = collect(self::PERMISSIONS)->map(
            fn (string $name): Permission => Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => $guardName,
            ])
        );

        foreach (self::ROLES as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', $guardName)->first();

            if (! $role) {
                continue;
            }

            $role->givePermissionTo($permissions->pluck('name')->all());
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
