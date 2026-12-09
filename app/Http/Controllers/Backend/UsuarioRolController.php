<?php

namespace App\Http\Controllers\Backend;

use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\PublicProfile;
use App\Models\Role;
use App\Models\User;
use App\Services\UserPurgeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class UsuarioRolController extends Controller
{
    public function __construct(private readonly UserPurgeService $userPurgeService) {}

    public function index(): Response
    {
        /** @var User $user */
        $user = auth()->user();

        $userLevel = $user->highestRoleLevel();
        $ownerId = $user->getOwnerId();
        $isMaster = $user->hasRole('Master');

        // Obtain visible users
        $usuarios = User::visibles()
            ->with('roles.permissions', 'permissions')
            ->orderBy('name')
            ->get()
            ->each(fn (User $visibleUser) => $visibleUser->setAttribute('is_owner', $visibleUser->isOwnerAccount()));

        // System roles (owner_id = null): filtered by level for non-Master
        $systemQuery = Role::with('permissions')
            ->whereNull('owner_id')
            ->orderBy('name');

        if (! $isMaster && $userLevel > 0) {
            $systemQuery->where('level', '>', $userLevel);
        }

        // Master includes roles from every business; other users keep their tenant scope.
        $customRoles = Role::with('permissions')
            ->whereNotNull('owner_id')
            ->when(! $isMaster, fn (Builder $query): Builder => $query->where('owner_id', $ownerId))
            ->orderBy('name')
            ->get();

        $roles = $systemQuery->get()->concat($customRoles);

        $permissions = Permission::orderBy('name')->get();

        // Map assignments
        $asignaciones = $usuarios->flatMap(function ($user) {
            return $user->roles->map(function ($role) use ($user) {
                return [
                    'id' => $user->id.'-'.$role->id,
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'user_avatar' => $user->profilePhotoUrl(),
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                    'type' => 'role',
                    'permissions' => $role->permissions->map(function ($p) {
                        return ['id' => $p->id, 'name' => $p->name];
                    }),
                ];
            });
        });

        // Master: fetch all users across all tenants for the Master panel
        $masterData = null;
        if ($isMaster) {
            $allUsers = User::with('roles', 'permissions')
                ->orderBy('created_at', 'desc')
                ->get()
                ->each(fn (User $visibleUser) => $visibleUser->setAttribute('is_owner', $visibleUser->isOwnerAccount()));

            $now = now();

            $newUsers7days = $allUsers->where('created_at', '>=', $now->copy()->subDays(7));
            $newUsers30days = $allUsers->filter(fn ($u) => $u->created_at && $u->created_at->between($now->copy()->subDays(30), $now->copy()->subDays(7), false)
            );

            $masterData = [
                'all_users' => $allUsers->values(),
                'new_users_7days' => $newUsers7days->values(),
                'new_users_7days_count' => $newUsers7days->count(),
                'new_users_30days' => $newUsers30days->values(),
                'new_users_30days_count' => $newUsers30days->count(),
            ];
        }

        return Inertia::render('Backend/UsuarioRol/Index', [
            'usuarios' => $usuarios,
            'roles' => $roles,
            'permisos' => $permissions,
            'grouped_permissions' => $isMaster
                ? PermissionHelper::getGroupedPermissions()
                : PermissionHelper::getGroupedPermissionsForUser($user),
            'grouped_permissions_by_resource' => $isMaster
                ? PermissionHelper::getGroupedPermissionsByModuleSubgroupResource()
                : PermissionHelper::getGroupedPermissionsForUserByModuleSubgroupResource($user),
            'usuariosRoles' => $asignaciones,
            'publicProfiles' => $userLevel <= 1
                ? PublicProfile::with('user')->orderBy('title')->get()
                : [],
            'is_master' => $isMaster,
            'can_delete_users' => $user->canDeletePlatformUsers(),
            'user_level' => $userLevel,
            'current_user_id' => $user->id,
            'masterData' => $masterData,
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $currentUser = auth()->user();

        if (! $currentUser->hasRole('Master')) {
            abort(403, 'Solo el Master puede crear usuarios globales.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $ownerId = $currentUser->getOwnerId();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'creator_id' => $currentUser->id,
            'owner_id' => $ownerId,
        ]);

        return redirect()->route('usuarios-roles.index')->with('success', "Usuario {$user->name} creado correctamente.");
    }

    public function toggleOfficial(PublicProfile $publicProfile): RedirectResponse
    {
        $ownerId = auth()->user()->getOwnerId();

        // For non-Master users, verify ownership
        if (! auth()->user()->hasRole('Master')) {
            $publicProfile = PublicProfile::whereHas('user', fn ($q) => $q->where('owner_id', $ownerId))
                ->findOrFail($publicProfile->id);
        }

        $publicProfile->update([
            'is_official' => ! $publicProfile->is_official,
        ]);

        return back()->with('success', 'Estado de insignia actualizado.');
    }

    public function toggleStatus(Request $request, PublicProfile $publicProfile): RedirectResponse
    {
        $ownerId = auth()->user()->getOwnerId();

        // For non-Master users, verify ownership
        if (! auth()->user()->hasRole('Master')) {
            $publicProfile = PublicProfile::whereHas('user', fn ($q) => $q->where('owner_id', $ownerId))
                ->findOrFail($publicProfile->id);
        }

        $validated = $request->validate([
            'field' => ['required', 'string', 'in:is_verified,is_official'],
            'value' => ['required', 'boolean'],
        ]);

        $publicProfile->update([
            $validated['field'] => $validated['value'],
        ]);

        $label = $validated['field'] === 'is_verified' ? 'Verificado' : 'Oficial';
        $status = $validated['value'] ? 'activado' : 'desactivado';

        return back()->with('success', "Insignia {$label} {$status} correctamente.");
    }

    public function updateStoreVerification(Request $request, PublicProfile $publicProfile): RedirectResponse
    {
        $validated = $request->validate([
            'verification_method' => ['present', 'nullable', 'in:in_person,video_call'],
        ]);

        $publicProfile->verification_method = $validated['verification_method'];
        $publicProfile->save();

        return back()->with('success', 'Verificación de tienda actualizada.');
    }

    public function store(Request $request)
    {
        $currentUser = $request->user();
        abort_unless($currentUser->can('admin.usuarios.edit'), 403);

        $permissionRules = ['nullable', 'integer', 'exists:permissions,id'];

        if (! $currentUser->hasRole('Master')) {
            $permissionRules[] = Rule::in($this->delegablePermissionIds($currentUser));
        }

        $validated = $request->validate([
            'usuario_id' => 'required|exists:users,id',
            'rol_id' => 'nullable|exists:roles,id',
            'permiso_id' => $permissionRules,
        ]);

        $user = User::visibles()->findOrFail($validated['usuario_id']);
        $currentUserLevel = $currentUser->highestRoleLevel();
        $ownerId = $currentUser->getOwnerId();

        // Prevent editing users of equal or higher level
        if ($currentUserLevel > 0 && $user->highestRoleLevel() <= $currentUserLevel) {
            abort(403, 'No tienes permiso para modificar a un usuario de este nivel.');
        }

        // Only Master can manage users outside their owner_id
        if (! $currentUser->hasRole('Master') && $user->getOwnerId() !== $ownerId) {
            abort(403, 'No puedes modificar usuarios de otro negocio.');
        }

        if (! empty($validated['rol_id'])) {
            $role = Role::findById($validated['rol_id']);

            if ($currentUserLevel > 0 && $role->level <= $currentUserLevel) {
                abort(403, 'No tienes permiso para asignar este rol.');
            }

            // Block assigning roles from other tenants
            if (! $role->isSystem() && $role->owner_id !== $ownerId) {
                abort(403, 'Este rol pertenece a otro negocio.');
            }

            abort_if(
                ! $currentUser->hasRole('Master')
                    && $role->permissions()->whereNotIn('permissions.id', $this->delegablePermissionIds($currentUser))->exists(),
                403
            );

            $user->assignRole($role);
        }

        if (! empty($validated['permiso_id'])) {
            $permission = Permission::findById($validated['permiso_id']);
            $user->givePermissionTo($permission);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Privilegios actualizados.']);
        }

        return to_route('usuarios-roles.index')->with('success', 'Privilegios actualizados.');
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $currentUser = auth()->user();

        if (! $currentUser->hasRole('Master') && ! $currentUser->can('admin.roles.custom')) {
            abort(403, 'No tienes permiso para crear roles.');
        }

        $validated = $request->validate([
            'name' => 'required|string|unique:roles,name',
            'permissions' => 'nullable|array',
        ]);

        // Non-Master: filter permissions to only what the user has
        $permissionsToAssign = $validated['permissions'] ?? [];
        $userPermissionIds = $this->delegablePermissionIds($currentUser);
        if (! $currentUser->hasRole('Master')) {
            $permissionsToAssign = array_values(array_intersect($permissionsToAssign, $userPermissionIds));
        }

        // Force level: at least the user's level + 1, minimum 3
        $userLevel = $currentUser->highestRoleLevel();
        $roleLevel = max($userLevel + 1, 3);

        $role = Role::create([
            'name' => $validated['name'],
            'owner_id' => $currentUser->hasRole('Master') ? null : $currentUser->getOwnerId(),
            'created_by' => $currentUser->id,
            'level' => $roleLevel,
        ]);

        if (! empty($permissionsToAssign)) {
            // Always include "ver dashboard" so users with this role can access the main layout
            $dashboardPermission = Permission::where('name', 'ver dashboard')->first();
            if ($dashboardPermission && ! in_array($dashboardPermission->id, $permissionsToAssign)
                && ($currentUser->hasRole('Master') || in_array($dashboardPermission->id, $userPermissionIds, true))) {
                $permissionsToAssign[] = $dashboardPermission->id;
            }

            $role->givePermissionTo($permissionsToAssign);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('usuarios-roles.index')->with('success', 'Rol creado correctamente.');
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $currentUser = auth()->user();

        // System roles: only Master can edit
        if ($role->isSystem() && ! $currentUser->hasRole('Master')) {
            abort(403, 'No puedes modificar roles del sistema.');
        }

        // Custom roles: check permission + ownership
        if (! $role->isSystem()) {
            if (! $currentUser->hasRole('Master') && ! $currentUser->can('admin.roles.custom')) {
                abort(403, 'No tienes permiso para modificar roles.');
            }

            if (! $currentUser->hasRole('Master') && (int) $role->owner_id !== $currentUser->getOwnerId()) {
                abort(403, 'Este rol pertenece a otro negocio.');
            }

            abort_if(! $currentUser->hasRole('Master') && $role->level <= $currentUser->highestRoleLevel(), 403);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|unique:roles,name,'.$role->id,
            'permissions' => 'nullable|array',
        ]);

        if ($request->filled('name')) {
            $role->update(['name' => $validated['name']]);
        }
        if ($request->has('permissions')) {
            $permissionsToSync = $validated['permissions'] ?? [];

            // Non-Master: filter permissions to only what the user has
            $userPermissionIds = $this->delegablePermissionIds($currentUser);
            if (! $currentUser->hasRole('Master')) {
                $permissionsToSync = array_values(array_intersect($permissionsToSync, $userPermissionIds));
            }

            // Ensure "ver dashboard" is always included when there are permissions assigned
            if (! empty($permissionsToSync)) {
                $dashboardPermission = Permission::where('name', 'ver dashboard')->first();
                if ($dashboardPermission && ! in_array($dashboardPermission->id, $permissionsToSync)
                    && ($currentUser->hasRole('Master') || in_array($dashboardPermission->id, $userPermissionIds, true))) {
                    $permissionsToSync[] = $dashboardPermission->id;
                }
            }

            $role->syncPermissions($permissionsToSync);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('usuarios-roles.index')->with('success', 'Rol actualizado.');
    }

    public function destroyRole(Role $role): RedirectResponse
    {
        $currentUser = auth()->user();

        if ($role->isSystem() && ! $currentUser->hasRole('Master')) {
            abort(403, 'No puedes eliminar roles del sistema.');
        }

        if (! $role->isSystem()) {
            if (! $currentUser->hasRole('Master') && ! $currentUser->can('admin.roles.custom')) {
                abort(403, 'No tienes permiso para eliminar roles.');
            }

            if (! $currentUser->hasRole('Master') && (int) $role->owner_id !== $currentUser->getOwnerId()) {
                abort(403, 'Este rol pertenece a otro negocio.');
            }

            abort_if(! $currentUser->hasRole('Master') && $role->level <= $currentUser->highestRoleLevel(), 403);
        }

        $role->delete();

        return redirect()->route('usuarios-roles.index')->with('success', 'Rol eliminado.');
    }

    /** @return list<int> */
    private function delegablePermissionIds(User $actor): array
    {
        return $actor->getAllPermissions()
            ->reject(fn (Permission $permission): bool => str_starts_with($permission->name, 'admin.'))
            ->pluck('id')
            ->all();
    }

    public function storePermission(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:permissions,name',
        ]);

        Permission::create(['name' => $validated['name']]);

        return redirect()->route('usuarios-roles.index')->with('success', 'Permiso creado correctamente.');
    }

    public function updatePermission(Request $request, Permission $permission): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:permissions,name,'.$permission->id,
        ]);

        $permission->update(['name' => $validated['name']]);

        return redirect()->route('usuarios-roles.index')->with('success', 'Permiso actualizado.');
    }

    public function destroyPermission(Permission $permission): RedirectResponse
    {
        $permission->delete();

        return redirect()->route('usuarios-roles.index')->with('success', 'Permiso eliminado.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $parts = explode('-', $id);
        if (count($parts) === 2) {
            $user = User::visibles()->find($parts[0]);
            $role = Role::findById($parts[1]);
            $currentUser = auth()->user();
            $currentUserLevel = $currentUser->highestRoleLevel();

            if ($user && $role) {
                if ($currentUserLevel > 0 && ($user->highestRoleLevel() <= $currentUserLevel || $role->level <= $currentUserLevel)) {
                    abort(403, 'No tienes permiso para quitar este rol o modificar a este usuario.');
                }

                if (! $currentUser->hasRole('Master') && $user->getOwnerId() !== $currentUser->getOwnerId()) {
                    abort(403, 'No puedes modificar usuarios de otro negocio.');
                }

                if (! $role->isSystem() && $role->owner_id !== $currentUser->getOwnerId()) {
                    abort(403, 'Este rol pertenece a otro negocio.');
                }

                $user->removeRole($role);
            }
        }

        return redirect()->route('usuarios-roles.index')->with('success', 'Asignación eliminada.');
    }

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        abort_unless(
            $currentUser->canDeletePlatformUsers(),
            403,
            'Solo el Master puede eliminar usuarios.'
        );

        if ($user->is($currentUser)) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        if ($user->hasRole('Master', 'web') && ! User::role('Master', 'web')->where('id', '!=', $user->id)->exists()) {
            return back()->with('error', 'No puedes eliminar al último usuario Master de la plataforma.');
        }

        try {
            $result = $this->userPurgeService->purge($user);
        } catch (Throwable $exception) {
            Log::error('No se pudo eliminar permanentemente un usuario', [
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return back()->with('error', 'No se pudo eliminar el usuario. La transacción fue revertida y no se modificó ningún dato.');
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()
            ->route('usuarios-roles.index')
            ->with(
                'success',
                "Usuario {$user->name} eliminado permanentemente junto con {$result['deleted_records']} registros y {$result['deleted_files']} archivos asociados."
            );
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $currentUser = auth()->user();
        $currentUserLevel = $currentUser->highestRoleLevel();
        $ownerId = $currentUser->getOwnerId();

        if ($currentUserLevel > 0 && $user->highestRoleLevel() <= $currentUserLevel) {
            abort(403, 'No tienes permiso para modificar a un usuario de este nivel.');
        }

        if (! $currentUser->hasRole('Master') && $user->getOwnerId() !== $ownerId) {
            abort(403, 'No puedes modificar usuarios de otro negocio.');
        }

        if (! $currentUser->hasRole('Master') && ! User::visibles()->where('id', $user->id)->exists()) {
            abort(403, 'No tienes permiso para modificar a este usuario.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'rut' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:255',
        ]);

        $user->update($validated);

        return redirect()->route('usuarios-roles.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function resetUserPassword(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser->can('admin.usuarios.edit'), 403);

        $ownerId = $currentUser->getOwnerId();

        if (! $currentUser->hasRole('Master') && $user->highestRoleLevel() <= $currentUser->highestRoleLevel()) {
            abort(403, 'No tienes permiso para modificar a un usuario de este nivel.');
        }

        if (! $currentUser->hasRole('Master') && $user->getOwnerId() !== $ownerId) {
            abort(403, 'No puedes modificar usuarios de otro negocio.');
        }

        if (! $currentUser->hasRole('Master') && ! User::visibles()->where('id', $user->id)->exists()) {
            abort(403, 'No tienes permiso para modificar a este usuario.');
        }

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->update(['password' => Hash::make($validated['password'])]);

        return redirect()->route('usuarios-roles.index')->with('success', 'Contraseña restablecida correctamente.');
    }

    public function toggleBan(User $user): RedirectResponse
    {
        $currentUser = auth()->user();
        $currentUserLevel = $currentUser->highestRoleLevel();

        if ($currentUserLevel > 0 && $user->highestRoleLevel() <= $currentUserLevel) {
            abort(403, 'No tienes permiso para bloquear a un usuario de este nivel.');
        }

        if ($user->is($currentUser)) {
            abort(403, 'No puedes bloquearte a ti mismo.');
        }

        if (! $currentUser->hasRole('Master') && ! User::visibles()->where('id', $user->id)->exists()) {
            abort(403, 'No tienes permiso para bloquear a este usuario.');
        }

        $user->is_active = ! $user->is_active;
        $user->banned_at = $user->is_active ? null : now();
        $user->save();

        $action = $user->is_active ? 'desbloqueado' : 'bloqueado';

        return redirect()->route('usuarios-roles.index')->with('success', "Usuario {$action} correctamente.");
    }
}
