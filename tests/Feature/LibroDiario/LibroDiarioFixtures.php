<?php

namespace Tests\Feature\LibroDiario;

use App\Models\User;
use App\Services\ApiTokenService;
use Spatie\Permission\Models\Permission;

class LibroDiarioFixtures
{
    /** @var list<string> */
    public const PERMISOS_MOVIMIENTOS = [
        'libro-diario.movimientos.viewAny',
        'libro-diario.movimientos.view',
        'libro-diario.movimientos.create',
        'libro-diario.movimientos.edit',
        'libro-diario.movimientos.delete',
        'libro-diario.movimientos.export',
    ];

    /** @var list<string> */
    public const PERMISOS_METAS = [
        'libro-diario.metas.viewAny',
        'libro-diario.metas.view',
        'libro-diario.metas.create',
        'libro-diario.metas.edit',
        'libro-diario.metas.delete',
    ];

    /** @var list<string> */
    public const PERMISOS_APORTES = [
        'libro-diario.aportes.create',
        'libro-diario.aportes.delete',
    ];

    /** @var list<string> */
    public const PERMISOS_REPORTES = [
        'libro-diario.reportes.viewAny',
    ];

    /** @var list<string> */
    public const PERMISOS_CONSEJOS = [
        'libro-diario.consejos.viewAny',
    ];

    /**
     * @return list<string>
     */
    public static function todosLosPermisos(): array
    {
        return array_values(array_unique(array_merge(
            self::PERMISOS_MOVIMIENTOS,
            self::PERMISOS_METAS,
            self::PERMISOS_APORTES,
            self::PERMISOS_REPORTES,
            self::PERMISOS_CONSEJOS,
        )));
    }

    /**
     * Crea el primer usuario (Super Admin) para que los siguientes usuarios
     * reciban el rol Usuario y no hereden privilegios de plataforma.
     */
    public static function dummySuperAdmin(): User
    {
        return User::factory()->create();
    }

    /**
     * @param  list<string>|null  $permisos  null = todos los permisos del módulo
     */
    public static function usuarioRegular(?array $permisos = null, bool $trialExpirado = false): User
    {
        if (User::query()->count() === 0) {
            self::dummySuperAdmin();
        }

        $user = User::factory()->create();
        $user->syncRoles(['Usuario']);

        $permisos ??= self::todosLosPermisos();

        if ($permisos !== []) {
            $user->givePermissionTo(self::asegurarPermisos($permisos));
        }

        if ($trialExpirado) {
            $user->forceFill([
                'trial_starts_at' => now()->subDays(30),
                'trial_ends_at' => now()->subDay(),
            ])->save();
        }

        return $user->fresh();
    }

    public static function usuarioSuperAdmin(): User
    {
        if (User::query()->count() === 0) {
            return self::dummySuperAdmin();
        }

        $user = User::factory()->create(['has_explicit_role' => true]);
        $user->assignRole('Super Admin');

        return $user->fresh();
    }

    /**
     * @param  list<string>  $permisos
     * @return list<Permission>
     */
    public static function asegurarPermisos(array $permisos): array
    {
        return array_map(
            static fn (string $permiso): Permission => Permission::firstOrCreate([
                'name' => $permiso,
                'guard_name' => 'web',
            ]),
            $permisos,
        );
    }

    /**
     * @return array<string, string>
     */
    public static function headersApi(User $user): array
    {
        $token = app(ApiTokenService::class)->issue($user, 'test-flutter', ['agent:read'])['token'];

        return [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$token,
        ];
    }
}
