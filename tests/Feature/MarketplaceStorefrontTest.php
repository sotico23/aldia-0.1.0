<?php

use App\Livewire\MarketplaceStore;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\SkuVariante;
use App\Models\SkuVarianteValor;
use App\Models\User;
use App\Models\Variante;
use App\Models\VarianteValor;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

test('las visitas inertia al perfil publico solicitan una carga completa', function () {
    $url = route('marketplace.show', 'tienda-publica');

    $this->withHeader('X-Inertia', 'true')
        ->get($url)
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $url);
});

test('Master publica o retira el método de verificación de una tienda', function () {
    $url = route('usuarios-roles.store-verification', $this->publicProfile);
    $storeUrl = route('marketplace.show', $this->publicProfile->slug);

    $this->actingAs($this->vendor)->patchJson($url, [
        'verification_method' => 'in_person',
    ])->assertForbidden();

    $master = User::factory()->create();
    $master->assignRole(Role::findOrCreate('Master', 'web'));
    $this->actingAs($master)->patchJson($url, [
        'verification_method' => 'email',
    ])->assertJsonValidationErrors('verification_method');

    foreach ([
        'in_person' => 'Tienda verificada en persona',
        'video_call' => 'Tienda verificada por videollamada',
    ] as $method => $label) {
        $this->patchJson($url, ['verification_method' => $method])->assertRedirect();
        $this->get($storeUrl)->assertOk()->assertSee($label);
    }

    $this->patchJson($url, ['verification_method' => null])->assertRedirect();
    $this->get($storeUrl)->assertOk()->assertDontSee('Tienda verificada por videollamada');
});

beforeEach(function () {
    $this->vendor = User::factory()->create();
    $this->buyer = User::factory()->create();

    $this->publicProfile = PublicProfile::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'is_active' => true,
    ]);

    $this->categoria = Categoria::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'nombre' => 'Accesorios',
        'activo' => true,
        'mostrar_en_perfil' => true,
        'public_profile_id' => $this->publicProfile->id,
    ]);

    $this->producto = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'codigo' => 'PRO-STORE-01',
        'nombre' => 'Botella de prueba',
        'descripcion' => 'Descripción ampliada del producto para la tienda pública.',
        'imagen' => 'productos/principal.jpg',
        'imagen2' => 'productos/secundaria.jpg',
        'precio_venta' => 4990,
        'activo' => true,
        'mostrar_en_perfil' => true,
        'tiene_variantes' => true,
    ]);

    $this->almacen = Almacen::factory()->create([
        'owner_id' => $this->vendor->id,
        'activo' => true,
    ]);

    Inventario::factory()->create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $this->almacen->id,
        'owner_id' => $this->vendor->id,
        'cantidad' => 12,
        'cantidad_minima' => 2,
    ]);

    $variante = Variante::create([
        'owner_id' => $this->vendor->id,
        'nombre' => 'Color',
        'tipo' => 'texto',
        'activo' => true,
    ]);

    $valor = VarianteValor::create([
        'variante_id' => $variante->id,
        'valor' => 'Rojo',
    ]);

    $sku = SkuVariante::create([
        'producto_id' => $this->producto->id,
        'sku' => 'PRO-STORE-01-ROJO',
        'precio_venta' => 4990,
        'precio_compra' => 2500,
        'stock' => 8,
        'stock_minimo' => 1,
        'activo' => true,
    ]);

    SkuVarianteValor::create([
        'sku_variante_id' => $sku->id,
        'variante_valor_id' => $valor->id,
    ]);
});

test('la tienda renderiza el catalogo livewire con el stock real', function () {
    $this->get(route('marketplace.show', $this->publicProfile->slug))
        ->assertSuccessful()
        ->assertSeeLivewire('marketplace-store')
        ->assertSee('Botella de prueba')
        ->assertSee('12 disponibles');
});

test('el componente calcula el stock sumando los inventarios del producto', function () {
    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->assertViewHas('totalProductos', 1)
        ->assertSee('Ver carrito (0)')
        ->assertSee('aria-controls="store-cart"', false)
        ->assertSee('id="store-cart"', false)
        ->call('agregar', $this->producto->id)
        ->assertSee('Ver carrito (1)')
        ->assertSet('carrito', [$this->producto->id => 1]);
});

test('la tienda lista todos los productos de su propietario sin aplicar filtros de visibilidad', function () {
    $productoLegado = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => null,
        'codigo' => 'PRO-STORE-LEGACY',
        'nombre' => 'Producto legado',
    ]);

    $productoNoVisible = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'codigo' => 'PRO-STORE-02',
        'nombre' => 'Producto no visible',
        'activo' => false,
        'mostrar_en_perfil' => false,
    ]);

    Producto::factory()->count(13)->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'nombre' => 'zz producto masivo',
    ]);

    Producto::factory()->create([
        'user_id' => $this->buyer->id,
        'owner_id' => $this->buyer->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'codigo' => 'PRO-STORE-03',
        'nombre' => 'Producto de otro propietario',
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->assertViewHas('totalProductos', 16)
        ->assertSee('Producto legado')
        ->assertSee('Producto no visible')
        ->assertSee($productoLegado->nombre)
        ->assertSee($productoNoVisible->nombre)
        ->assertDontSee('Producto de otro propietario');
});

test('el filtro por almacen limita los productos mostrados', function () {
    $otroAlmacen = Almacen::factory()->create([
        'owner_id' => $this->vendor->id,
        'activo' => true,
    ]);

    Inventario::factory()->create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $otroAlmacen->id,
        'owner_id' => $this->vendor->id,
        'cantidad' => 5,
        'cantidad_minima' => 1,
    ]);

    $productoSinInventario = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'nombre' => 'Producto sin inventario',
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->call('setFiltroAlmacen', $otroAlmacen->id)
        ->assertViewHas('totalProductos', 1)
        ->assertSee('Botella de prueba')
        ->assertDontSee($productoSinInventario->nombre);
});

test('la ruta de todas las categorias lista las categorias visibles de la tienda', function () {
    $this->get(route('marketplace.categories', $this->publicProfile->slug))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketplace/categories')
            ->has('categorias', 1)
            ->where('categorias.0.nombre', 'Accesorios')
        );
});

test('la cabecera cuenta valoraciones y reacciones guardadas por usuario', function () {
    $slug = $this->publicProfile->slug;

    Livewire::actingAs($this->buyer)
        ->test(MarketplaceStore::class, ['slug' => $slug])
        ->assertSee('Sin valoraciones')
        ->call('reaccionar', 1)
        ->call('valorar', 5)
        ->call('valorar', 5)
        ->assertSee('1 Me gusta')
        ->assertSee('1 valoración')
        ->assertViewHas('promedio', '5.0')
        ->call('valorar', 6)
        ->assertViewHas('promedio', '5.0');

    Livewire::actingAs($this->vendor)
        ->test(MarketplaceStore::class, ['slug' => $slug])
        ->call('valorar', 3)
        ->call('reaccionar', 1)
        ->assertSee('2 Me gusta')
        ->assertSee('2 valoraciones')
        ->assertViewHas('promedio', '4.0')
        ->call('reaccionar', -1)
        ->assertSee('1 Me gusta')
        ->assertSee('1 No me gusta')
        ->call('reaccionar', 0)
        ->assertSee('0 No me gusta')
        ->call('valorar', 1);

    $this->get(route('marketplace.show', $slug))
        ->assertSuccessful()
        ->assertSee('1 Me gusta')
        ->assertSee('0 No me gusta')
        ->assertSee('2 valoraciones')
        ->assertSee('3.0');

    expect($this->publicProfile->reactions()->count())->toBe(2);
});

test('la tienda publica requiere una cuenta para votar', function () {
    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->call('reaccionar', -1)
        ->call('valorar', 3)
        ->assertSee('0 No me gusta')
        ->assertSee('Sin valoraciones');

    expect($this->publicProfile->reactions()->exists())->toBeFalse();
});

test('la ruta de reacciones actualiza estrellas y corazon en el mismo voto', function () {
    $slug = $this->publicProfile->slug;
    $this->actingAs($this->buyer)
        ->from(route('marketplace.show', $slug))
        ->post(route('marketplace.react', $slug), ['like' => true, 'rating' => 4])
        ->assertRedirect(route('marketplace.show', $slug));

    $reaction = $this->publicProfile->reactions()->sole();
    expect((int) $reaction->like)->toBe(1)
        ->and((int) $reaction->rating)->toBe(4);
});

test('el enlace del catálogo deja primero el artículo elegido en su tienda', function () {
    Producto::factory()->create([
        'owner_id' => $this->vendor->id, 'user_id' => $this->vendor->id,
        'public_profile_id' => $this->publicProfile->id, 'nombre' => 'Alfombra azul',
    ]);
    $this->get(route('marketplace.show', ['slug' => $this->publicProfile->slug, 'producto' => $this->producto->id]))
        ->assertOk()->assertSeeInOrder(['id="producto-'.$this->producto->id.'"', 'Alfombra azul'], false);
});

test('la tarjeta del producto abre el modal con fotos, video, precio, descripcion y boton de agregar', function () {
    $this->producto->update([
        'imagen3' => 'productos/tercera.jpg',
        'video' => 'productos/videos/demo.mp4',
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->assertSet('productoDetalleId', null)
        ->assertSee('wire:click="abrirDetalle('.$this->producto->id.')"', false)
        ->call('abrirDetalle', $this->producto->id)
        ->assertSet('productoDetalleId', $this->producto->id)
        ->assertSet('indiceImagenDetalle', 0)
        ->assertViewHas('imagenesDetalle', fn (array $imagenes): bool => count($imagenes) === 3
            && str_ends_with($imagenes[0], '/storage/productos/principal.jpg')
            && str_ends_with($imagenes[1], '/storage/productos/secundaria.jpg')
            && str_ends_with($imagenes[2], '/storage/productos/tercera.jpg'))
        ->assertViewHas('videoDetalle', fn (?string $video): bool => is_string($video)
            && str_ends_with($video, '/storage/productos/videos/demo.mp4'))
        ->assertSee('aria-modal="true"', false)
        ->assertSee('Botella de prueba')
        ->assertSee('$4.990')
        ->assertSee('Descripción ampliada del producto')
        ->assertSee('Agregar al carrito')
        ->assertSee('<video', false)
        ->assertSee('src="'.asset('storage/productos/videos/demo.mp4').'"', false)
        ->call('seleccionarImagenDetalle', 2)
        ->assertSet('indiceImagenDetalle', 2)
        ->call('agregarDesdeDetalle')
        ->assertSet('carrito', [$this->producto->id => 1])
        ->assertSet('productoDetalleId', null)
        ->assertSee('Ver carrito (1)');
});

test('el modal ignora productos de otra tienda y se cierra correctamente', function () {
    $productoAjeno = Producto::factory()->create([
        'user_id' => $this->buyer->id,
        'owner_id' => $this->buyer->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'nombre' => 'Producto de otro propietario',
    ]);

    Livewire::test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->call('abrirDetalle', $productoAjeno->id)
        ->assertSet('productoDetalleId', null)
        ->assertViewHas('productoDetalle', null)
        ->call('abrirDetalle', $this->producto->id)
        ->assertSet('productoDetalleId', $this->producto->id)
        ->call('seleccionarImagenDetalle', 1)
        ->assertSet('indiceImagenDetalle', 1)
        ->assertSee('Cerrar detalle')
        ->call('cerrarDetalle')
        ->assertSet('productoDetalleId', null)
        ->assertSet('indiceImagenDetalle', 0)
        ->assertViewHas('productoDetalle', null);
});

test('el filtro de almacen de la URL se aplica al abrir la tienda', function () {
    $otroAlmacen = Almacen::factory()->create([
        'owner_id' => $this->vendor->id,
        'activo' => true,
    ]);

    Inventario::factory()->create([
        'producto_id' => $this->producto->id,
        'almacen_id' => $otroAlmacen->id,
        'owner_id' => $this->vendor->id,
        'cantidad' => 5,
        'cantidad_minima' => 1,
    ]);

    $productoSoloEnAlmacenPrincipal = Producto::factory()->create([
        'user_id' => $this->vendor->id,
        'owner_id' => $this->vendor->id,
        'categoria_id' => $this->categoria->id,
        'public_profile_id' => $this->publicProfile->id,
        'nombre' => 'Producto solo en almacén principal',
    ]);

    Inventario::factory()->create([
        'producto_id' => $productoSoloEnAlmacenPrincipal->id,
        'almacen_id' => $this->almacen->id,
        'owner_id' => $this->vendor->id,
        'cantidad' => 4,
        'cantidad_minima' => 1,
    ]);

    Livewire::withQueryParams(['filtroAlmacen' => $otroAlmacen->id])
        ->test(MarketplaceStore::class, ['slug' => $this->publicProfile->slug])
        ->assertSet('filtroAlmacen', (int) $otroAlmacen->id)
        ->assertViewHas('totalProductos', 1)
        ->assertSee('Botella de prueba')
        ->assertDontSee($productoSoloEnAlmacenPrincipal->nombre);
});
