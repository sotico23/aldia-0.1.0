<?php

use App\Models\User;
use App\Support\CommercialGuides;
use App\Support\PlatformGuides;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->syncRoles([]);
    $this->user->syncPermissions([Permission::findOrCreate('lms.cursos.viewAny')]);
});

test('organiza las guías de la plataforma desde el catálogo de aprendizaje', function () {
    $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LMS/Courses/CommercialGuides')
            ->where('guide', null)
            ->has('groups', 18)
            ->where('groups.0.title', 'Base Comercial')
            ->has('groups.0.guides', 4)
            ->where('groups.1.title', 'CRM & Ventas')
            ->has('groups.1.guides', 7)
            ->where('groups.3.title', 'Operaciones e Inventario'));
});

test('las nuevas guías cubren los destinos del menú y tienen contenido para practicar', function () {
    $guides = collect(PlatformGuides::groups())->collapse();
    $destinations = $guides->map(fn (array $guide) => route($guide['route'], absolute: false));

    expect($guides)->toHaveCount(72)
        ->and($destinations->unique())->toHaveCount(72);

    $navigation = file_get_contents(resource_path('js/config/navigation.ts'));
    preg_match_all("/buildRouteUrl\('([^']+)'\)/", $navigation, $menu);
    $commercial = collect(CommercialGuides::all())->map(fn (array $guide) => route($guide['route'], absolute: false));
    expect(array_diff($menu[1], [...$destinations, ...$commercial]))->toBe([]);

    foreach ($guides as $guide) {
        expect($guide['steps'])->toHaveCount(3)
            ->and($guide['screen'])->not->toBeEmpty()
            ->and($guide['example'])->not->toBeEmpty()
            ->and($guide['practice'])->not->toBeEmpty();
    }
});

test('abre una guía adicional y ofrece navegación en ambas direcciones', function () {
    $this->user->givePermissionTo(Permission::findOrCreate('inventario.inventarios.viewAny'));

    $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides', 'inventarios'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('guide.title', 'Inventario')
            ->where('guide.moduleUrl', '/inventarios')
            ->where('previous.slug', 'mi-informacion')
            ->where('next.slug', 'movimientos'));
});

test('los 83 destinos corresponden a la ruta GET que atiende cada módulo', function () {
    $guides = collect(CommercialGuides::all())->merge(collect(PlatformGuides::groups())->collapse());

    expect($guides)->toHaveCount(83);

    foreach ($guides as $guide) {
        $destination = route($guide['route'], absolute: false);
        $matchedRoute = Route::getRoutes()->match(Request::create($destination, 'GET'));

        expect($matchedRoute->getName())->toBe($guide['route'], $destination);
    }
});

test('el destino publicado por una guía comercial carga su vista operativa', function (string $slug, string $permission, string $heading) {
    $this->user->givePermissionTo(Permission::findOrCreate($permission));

    $guide = $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides', $slug))
        ->assertOk()
        ->inertiaProps('guide.moduleUrl');

    $this->get($guide)->assertOk()->assertSee($heading);
})->with([
    ['categorias', 'comercial.categorias.viewAny', 'Categorías'],
    ['productos', 'comercial.productos.viewAny', 'Catálogo de productos'],
]);

test('ofrece las guías de áreas restringidas sin enlazar módulos exclusivos', function (string $slug) {
    $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides', $slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('guide.moduleUrl', null)
            ->has('guide.steps', 3));
})->with(['pasarelas-plataforma', 'configuracion-web-login-y-apk', 'repartidor-mapa']);

test('cada guía muestra pasos y un ejemplo con un enlace permitido al módulo', function (string $slug, string $permission) {
    $this->user->givePermissionTo(Permission::findOrCreate($permission));

    $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides', $slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LMS/Courses/CommercialGuides')
            ->has('guide.screen')
            ->has('guide.example')
            ->has('guide.steps', 3)
            ->has('guide.practice')
            ->where('guide.moduleUrl', '/'.$slug));
})->with([
    ['categorias', 'comercial.categorias.viewAny'],
    ['productos', 'comercial.productos.viewAny'],
    ['clientes', 'comercial.clientes.viewAny'],
    ['almacenes', 'inventario.almacenes.viewAny'],
    ['prospectos', 'comercial.prospectos.viewAny'],
    ['oportunidades', 'comercial.oportunidades.viewAny'],
    ['cotizaciones', 'comercial.cotizaciones.viewAny'],
    ['ventas', 'ventas.ventas.viewAny'],
    ['campanas', 'comercial.campanas.viewAny'],
    ['call-center', 'comercial.call-center.viewAny'],
    ['tickets', 'comercial.tickets.viewAny'],
]);

test('permite aprender sin acceso al módulo operativo y enlaza la siguiente guía', function () {
    $this->actingAs($this->user)
        ->get(route('lms.courses.commercial-guides', 'categorias'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('guide.moduleUrl', null)
            ->where('next.slug', 'productos'));

    $this->get(route('lms.courses.commercial-guides', 'inexistente'))->assertNotFound();
});

test('requiere acceso al catálogo de aprendizaje', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('lms.courses.commercial-guides'))
        ->assertForbidden();
});
