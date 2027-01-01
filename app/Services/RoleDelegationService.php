<?php

namespace App\Services;

use App\Models\Repartidor;
use App\Models\Role as AppRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;

class RoleDelegationService
{
    /**
     * Roles base de sistema que un usuario no privilegiado puede delegar si
     * posee todos sus permisos. Master, Super Admin, Administrador, Owner,
     * Cliente y Proveedor quedan excluidos.
     *
     * @return list<string>
     */
    private function delegableBaseRoleNames(): array
    {
        return array_values(array_unique([
            Repartidor::defaultRole(),
            'Usuario',
            'Empleado',
        ]));
    }

    public function isPrivileged(User $actor): bool
    {
        return $actor->hasAnyRole(['Master', 'Super Admin']);
    }

    /**
     * Permisos que el actor puede delegar. Los privilegiados pueden delegar
     * todos; el resto solo los que posee, excluyendo permisos de plataforma.
     *
     * @return Collection<int, Permission>
     */
    public function delegablePermissions(User $actor): Collection
    {
        if ($this->isPrivileged($actor)) {
            return Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get();
        }

        return $actor->getAllPermissions()
            ->filter(fn (Permission $permission): bool => $permission->guard_name === 'web'
                && ! str_starts_with($permission->name, 'admin.'))
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    /**
     * @return list<int>
     */
    public function delegablePermissionIds(User $actor): array
    {
        return $this->delegablePermissions($actor)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return EloquentCollection<int, AppRole>
     */
    public function visibleRoles(User $actor): EloquentCollection
    {
        $query = AppRole::query()
            ->with('permissions')
            ->where('guard_name', 'web')
            ->orderBy('name');

        if ($this->isPrivileged($actor)) {
            return $query->get();
        }

        $ownerId = $actor->getOwnerId();
        $allowedPermissionIds = $this->delegablePermissionIds($actor);

        $query->where(function (Builder $query) use ($ownerId): void {
            $query->where(function (Builder $query) use ($ownerId): void {
                $query->whereNotNull('owner_id')->where('owner_id', $ownerId);
            })->orWhere(function (Builder $query): void {
                $query->whereNull('owner_id')->whereIn('name', $this->delegableBaseRoleNames());
            });
        });

        if ($allowedPermissionIds === []) {
            $query->whereDoesntHave('permissions');
        } else {
            $query->whereDoesntHave(
                'permissions',
                fn (Builder $permissions): Builder => $permissions->whereNotIn('permissions.id', $allowedPermissionIds)
            );
        }

        return $query->get();
    }

    public function canViewRole(User $actor, SpatieRole $role): bool
    {
        if ($this->isPrivileged($actor)) {
            return true;
        }

        if ($role->guard_name !== 'web') {
            return false;
        }

        if ($role->owner_id === null) {
            if (! in_array($role->name, $this->delegableBaseRoleNames(), true)) {
                return false;
            }
        } elseif ((int) $role->owner_id !== $actor->getOwnerId()) {
            return false;
        }

        $allowedPermissionIds = $this->delegablePermissionIds($actor);

        foreach ($this->rolePermissionIds($role) as $permissionId) {
            if (! in_array($permissionId, $allowedPermissionIds, true)) {
                return false;
            }
        }

        return true;
    }

    public function canCreateRole(User $actor): bool
    {
        return $this->isPrivileged($actor) || $actor->can('admin.roles.custom');
    }

    public function canManageRole(User $actor, SpatieRole $role): bool
    {
        if ($this->isPrivileged($actor)) {
            return true;
        }

        if (! $this->canViewRole($actor, $role)) {
            return false;
        }

        if ($role->owner_id === null) {
            return false;
        }

        if (! $actor->can('admin.roles.custom')) {
            return false;
        }

        return (int) $role->level > $actor->highestRoleLevel();
    }

    public function canAssignRole(User $actor, SpatieRole $role): bool
    {
        return $this->isPrivileged($actor) || $this->canViewRole($actor, $role);
    }

    public function canAssignDriverRole(User $actor): bool
    {
        if ($this->isPrivileged($actor)) {
            return true;
        }

        $driverRole = AppRole::query()
            ->with('permissions')
            ->where('guard_name', 'web')
            ->whereNull('owner_id')
            ->where('name', Repartidor::defaultRole())
            ->first();

        return $driverRole !== null && $this->canViewRole($actor, $driverRole);
    }

    public function isDriverRole(SpatieRole $role): bool
    {
        return $role->guard_name === 'web'
            && $role->owner_id === null
            && $role->name === Repartidor::defaultRole();
    }

    /**
     * Roles que el actor puede asignar desde el selector de /empleados.
     * Los privilegiados ven todos los roles web; el resto ve los roles custom
     * visibles de su tenant y el rol base de repartidor cuando puede asignarlo.
     *
     * @return EloquentCollection<int, AppRole>
     */
    public function selectableEmployeeRoles(User $actor): EloquentCollection
    {
        $roles = $this->visibleRoles($actor);

        if ($this->isPrivileged($actor)) {
            return $roles->values();
        }

        $puedeAsignarRepartidor = $this->canAssignDriverRole($actor);

        return $roles
            ->filter(fn (SpatieRole $role): bool => $role->owner_id !== null
                || ($puedeAsignarRepartidor && $this->isDriverRole($role)))
            ->values();
    }

    public function canAssignEmployeeRole(User $actor, SpatieRole $role): bool
    {
        if ($this->isPrivileged($actor)) {
            return $role->guard_name === 'web';
        }

        if ($role->guard_name !== 'web') {
            return false;
        }

        if ($this->isDriverRole($role)) {
            return $this->canAssignDriverRole($actor);
        }

        return $role->owner_id !== null
            && $this->canViewRole($actor, $role);
    }

    /**
     * @param  list<int|string>  $permissionIds
     *
     * @throws ValidationException
     */
    public function validateGrantablePermissions(User $actor, array $permissionIds, string $field = 'permissions'): void
    {
        $normalized = array_map(fn (int|string $id): int => (int) $id, $permissionIds);
        $allowedPermissionIds = $this->delegablePermissionIds($actor);

        if (array_diff($normalized, $allowedPermissionIds) !== []) {
            throw ValidationException::withMessages([
                $field => 'No puedes asignar permisos que no posees o que no son delegables.',
            ]);
        }
    }

    public function canManageTargetAccount(User $actor, User $target): bool
    {
        if ($this->isPrivileged($actor)) {
            return true;
        }

        $roles = $target->relationLoaded('roles')
            ? $target->roles
            : $target->roles()->with('permissions')->get();

        foreach ($roles as $role) {
            if (! $this->canViewRole($actor, $role)) {
                return false;
            }
        }

        $allowedPermissionIds = $this->delegablePermissionIds($actor);
        $directPermissionIds = $target->permissions()
            ->where('permissions.guard_name', 'web')
            ->pluck('permissions.id')
            ->map(fn (mixed $id): int => (int) $id);

        foreach ($directPermissionIds as $permissionId) {
            if (! in_array($permissionId, $allowedPermissionIds, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<int>
     */
    private function rolePermissionIds(SpatieRole $role): array
    {
        $permissions = $role->relationLoaded('permissions')
            ? $role->permissions
            : $role->permissions()->get();

        return $permissions
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
