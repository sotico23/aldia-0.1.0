<?php

use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('shows active stores to visitors without sharing private account data', function () {
    $owner = User::factory()->create();
    $store = PublicProfile::factory()->for($owner)->create(['owner_id' => $owner->getOwnerId()]);
    PublicProfile::factory()->for($owner)->create([
        'owner_id' => $owner->getOwnerId(),
        'is_active' => false,
    ]);

    $this->withoutVite()
        ->get('/tiendas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/index')
            ->where('auth.user', null)
            ->has('profiles.data', 1)
            ->where('profiles.data.0.slug', $store->slug)
            ->where('profiles.data.0.user.name', $owner->name)
            ->missing('profiles.data.0.user.email')
            ->missing('profiles.data.0.email'));
});

it('redirects the previous store directory URL to the public directory', function () {
    $this->get('/tienda')
        ->assertStatus(301)
        ->assertRedirect('/tiendas');
});

test('solo Master administra cuatro espacios y los anuncios vencen', function () {
    $admin = User::factory()->create();
    $other = User::factory()->create();
    $permission = Permission::findOrCreate('admin.web-settings.viewAny', 'web');
    $other->givePermissionTo($permission);
    $admin->givePermissionTo($permission);
    $admin->assignRole(Role::findOrCreate('Master', 'web'));
    $shops = PublicProfile::factory()->count(9)->create(['is_active' => true]);
    $url = fn ($store) => route('configuracion-web.ads.update', $store->id);
    $this->actingAs($other)->patchJson($url($shops[0]), ['days' => 1])->assertForbidden();
    $this->actingAs($admin)->getJson(route('configuracion-web.ads.index'))->assertOk();
    $this->patchJson($url($shops[0]), ['days' => 2])->assertUnprocessable();
    foreach ([1, 3, 5, 7] as $i => $days) {
        $this->patchJson($url($shops[$i]), ['days' => $days])->assertOk();
    }
    $this->patchJson($url($shops[4]), ['days' => 3])->assertUnprocessable();
    Pedido::factory()->create(['public_profile_id' => $shops[8]->id, 'estado' => 'entregado']);
    $this->withoutVite()->get('/tiendas')->assertInertia(fn (Assert $page) => $page
        ->has('ads', 4)->has('profiles.data', 4)->where('profiles.data.0.id', $shops[8]->id)
        ->where('profiles.data.1.id', $shops[4]->id));
    $this->travel(25)->hours();
    $this->get('/tiendas')->assertInertia(fn (Assert $page) => $page->has('ads', 3));
    $this->patchJson($url($shops[4]), ['days' => 3])->assertOk();
    $this->patchJson($url($shops[4]), ['days' => 0])->assertOk();
    $this->getJson(route('configuracion-web.ads.index'))->assertJsonPath('occupied', 3);
});

test('el catálogo intercala tiendas y filtra productos publicados por categoría y precio', function () {
    foreach (['Sur', 'Norte'] as $name) {
        $user = User::factory()->create();
        $store = PublicProfile::factory()->for($user)->create(['owner_id' => $user->id, 'title' => $name]);
        $cat = Categoria::factory()->create(['owner_id' => $user->id, 'public_profile_id' => $store->id, 'activo' => true, 'mostrar_en_perfil' => true, 'nombre' => 'Café']);
        foreach ([700, 500, 100] as $price) {
            Producto::factory()->create(['nombre' => 'Grano', 'precio_venta' => $price, 'activo' => true, 'mostrar_en_perfil' => $price !== 100, 'owner_id' => $user->id, 'public_profile_id' => $store->id, 'categoria_id' => $cat->id]);
        }
    }
    $this->withoutVite()->get('/tiendas')->assertInertia(fn (Assert $page) => $page->has('products.data', 4)
        ->where('products.data.0.store', 'Norte')->where('products.data.1.store', 'Sur')->missing('products.data.0.precio_compra'));
    $this->get(route('marketplace.index', ['q' => 'Sur', 'category' => 'Café', 'sort' => 'asc']))->assertInertia(fn (Assert $page) => $page
        ->has('products.data', 2)->where('products.data.0.price', 500)->where('matches.0.title', 'Sur'));
});
