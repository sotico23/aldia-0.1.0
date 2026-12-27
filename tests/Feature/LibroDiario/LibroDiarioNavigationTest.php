<?php

use App\Livewire\AppSidebar;
use App\Models\WebSetting;
use App\Support\SidebarNavigation;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\LibroDiario\LibroDiarioFixtures;

test('sidebar define Libro Diario como grupo independiente después de Comercial', function () {
    $items = config('sidebar-navigation');
    $groups = array_map(static fn (array $item): ?string => $item['group'] ?? null, $items);

    $comercial = array_search('COMERCIAL', $groups, true);
    $libroDiario = array_search('LIBRO DIARIO', $groups, true);

    expect($comercial)->not->toBeFalse()
        ->and($libroDiario)->not->toBeFalse()
        ->and($libroDiario)->toBe($comercial + 1);

    $modulo = $items[$libroDiario];

    expect($modulo['title'])->toBe('Libro Diario')
        ->and($modulo['href'])->toBe('#libro-diario')
        ->and($modulo['icon'])->toBe('BookOpen')
        ->and($modulo)->not->toHaveKey('permission');

    foreach ($modulo['items'] as $submenu) {
        expect($submenu)->not->toHaveKey('permission');
    }

    $submenus = array_map(
        static fn (array $item): array => [$item['title'], $item['href']],
        $modulo['items'],
    );

    expect($submenus)->toBe([
        ['Movimientos', '/libro-diario/movimientos'],
        ['Metas Financieras', '/libro-diario/metas'],
        ['Gráficos y Reportes', '/libro-diario/graficos'],
        ['Consejos de Administración', '/libro-diario/consejos'],
    ]);
});

test('el sidebar de React incluye Libro Diario como grupo independiente sin permisos después de Comercial', function () {
    $reactNav = file_get_contents(resource_path('js/config/navigation.ts'));

    $inicio = strpos($reactNav, "group: 'LIBRO DIARIO'");
    $fin = strpos($reactNav, "group: 'OPERACIONES'");

    expect($inicio)->not->toBeFalse()
        ->and($fin)->not->toBeFalse()
        ->and(strpos($reactNav, "group: 'COMERCIAL'"))->toBeLessThan($inicio)
        ->and($inicio)->toBeLessThan($fin);

    $bloque = substr($reactNav, $inicio, $fin - $inicio);

    expect($reactNav)->toContain("title: 'Libro Diario'")
        ->and($bloque)
        ->toContain('icon: BookOpen')
        ->toContain("buildRouteUrl('/libro-diario/movimientos')")
        ->toContain("buildRouteUrl('/libro-diario/metas')")
        ->toContain("buildRouteUrl('/libro-diario/graficos')")
        ->toContain("buildRouteUrl('/libro-diario/consejos')")
        ->not->toContain('permission');
});

test('sidebar muestra todos los submenús de Libro Diario a cualquier usuario autenticado sin permisos', function () {
    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $visiblesSinPermisos = SidebarNavigation::filter(config('sidebar-navigation'), $sinPermisos);
    $moduloSinPermisos = collect($visiblesSinPermisos)->firstWhere('group', 'LIBRO DIARIO');

    expect($moduloSinPermisos)->not->toBeNull()
        ->and(collect($moduloSinPermisos['items'])->pluck('title')->all())->toBe([
            'Movimientos',
            'Metas Financieras',
            'Gráficos y Reportes',
            'Consejos de Administración',
        ]);

    $parcial = LibroDiarioFixtures::usuarioRegular([
        'libro-diario.movimientos.viewAny',
    ]);

    $visibles = SidebarNavigation::filter(config('sidebar-navigation'), $parcial);
    $modulo = collect($visibles)->firstWhere('group', 'LIBRO DIARIO');

    expect(collect($modulo['items'])->pluck('title')->all())->toBe([
        'Movimientos',
        'Metas Financieras',
        'Gráficos y Reportes',
        'Consejos de Administración',
    ]);

    $superAdmin = LibroDiarioFixtures::usuarioSuperAdmin();
    $visiblesAdmin = SidebarNavigation::filter(config('sidebar-navigation'), $superAdmin);
    $moduloAdmin = collect($visiblesAdmin)->firstWhere('group', 'LIBRO DIARIO');

    expect($moduloAdmin)->not->toBeNull()
        ->and(collect($moduloAdmin['items'])->pluck('title')->all())->toBe([
            'Movimientos',
            'Metas Financieras',
            'Gráficos y Reportes',
            'Consejos de Administración',
        ]);
});

test('el componente AppSidebar muestra el grupo Libro Diario a usuarios sin permisos', function () {
    Cache::forever('web_settings:latest', new WebSetting([
        'app_name' => 'RedCliente',
        'app_logo' => '/logo.png',
    ]));
    $this->withoutVite();

    $this->actingAs(LibroDiarioFixtures::usuarioRegular([]));

    Livewire::test(AppSidebar::class)
        ->assertSuccessful()
        ->assertSee('LIBRO DIARIO')
        ->assertSee('Libro Diario')
        ->assertSee('Movimientos')
        ->assertSee('Metas Financieras')
        ->assertSee('Gráficos y Reportes')
        ->assertSee('Consejos de Administración');
});

test('la migración de permisos crea los permisos y los asigna solo a los roles definidos', function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();

    $permisos = LibroDiarioFixtures::todosLosPermisos();

    Permission::query()->whereIn('name', $permisos)->delete();

    $rolesEsperados = ['Master', 'Super Admin', 'Administrador', 'Usuario'];

    foreach ($rolesEsperados as $nombreRol) {
        Role::firstOrCreate(['name' => $nombreRol, 'guard_name' => 'web']);
    }

    $empleado = Role::firstOrCreate(['name' => 'Empleado', 'guard_name' => 'web']);
    $custom = Role::firstOrCreate(['name' => 'Contador', 'guard_name' => 'web']);

    $migracion = require database_path('migrations/2026_12_27_004942_add_libro_diario_permissions.php');
    $migracion->up();

    expect(Permission::query()->whereIn('name', $permisos)->count())->toBe(count($permisos));

    foreach ($rolesEsperados as $nombreRol) {
        $rol = Role::query()->where('name', $nombreRol)->where('guard_name', 'web')->firstOrFail();

        expect($rol->hasAllPermissions($permisos))->toBeTrue("El rol {$nombreRol} debe tener todos los permisos de Libro Diario.");
    }

    expect($empleado->fresh()->hasAnyPermission($permisos))->toBeFalse()
        ->and($custom->fresh()->hasAnyPermission($permisos))->toBeFalse();

    $migracion->down();

    expect(Permission::query()->whereIn('name', $permisos)->count())->toBe(0);
});

test('PermissionsSeeder otorga los permisos de Libro Diario a Usuario y no a Empleado ni roles personalizados', function () {
    $this->seed(PermissionsSeeder::class);

    $permisos = LibroDiarioFixtures::todosLosPermisos();
    $usuario = Role::query()->where('name', 'Usuario')->where('guard_name', 'web')->firstOrFail();
    $empleado = Role::query()->where('name', 'Empleado')->where('guard_name', 'web')->firstOrFail();
    $admin = Role::query()->where('name', 'Administrador')->where('guard_name', 'web')->firstOrFail();

    expect($usuario->hasAllPermissions($permisos))->toBeTrue()
        ->and($admin->hasAllPermissions($permisos))->toBeTrue()
        ->and($empleado->hasAnyPermission($permisos))->toBeFalse();

    foreach ($permisos as $permiso) {
        expect(Permission::query()->where('name', $permiso)->exists())->toBeTrue();
    }
});
