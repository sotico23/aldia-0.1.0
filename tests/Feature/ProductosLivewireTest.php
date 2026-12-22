<?php

use App\Livewire\Productos\Index;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\SkuVariante;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function productosLivewireTenantUser(): User
{
    $user = User::factory()->create();
    $user->syncRoles([]);
    foreach (['comercial.productos.viewAny', 'comercial.productos.create', 'comercial.productos.edit', 'comercial.productos.delete'] as $permiso) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $permiso]));
    }

    return $user;
}

beforeEach(function () {
    $this->user = User::factory()->create();
    foreach (['comercial.productos.viewAny', 'comercial.productos.create', 'comercial.productos.edit', 'comercial.productos.delete'] as $permiso) {
        $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $permiso]));
    }
    $this->actingAs($this->user);
});

test('crea un producto desde el modal Livewire', function () {
    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'LIVE-001')
        ->set('form.nombre', 'Producto Livewire')
        ->set('form.precio_compra', 1000)
        ->set('form.precio_venta', 2000)
        ->set('form.envio_gratis', true)
        ->set('form.envio_gratis_comuna', 'Ñuñoa')
        ->set('form.precio_envio', 3000)
        ->set('form.stock', 10)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Producto creado correctamente.')
        ->assertNoRedirect();

    $this->assertDatabaseHas('productos', [
        'codigo' => 'LIVE-001',
        'nombre' => 'Producto Livewire',
        'envio_gratis' => true,
        'envio_gratis_comuna' => 'Ñuñoa',
        'precio_envio' => 3000,
        'owner_id' => $this->user->getOwnerId(),
    ]);
});

test('el modal separa envío e imágenes y usa una sola carga múltiple de fotos', function () {
    Livewire::test(Index::class)
        ->call('nueva')
        ->assertSee('Unidad, medida y envase')
        ->assertSee('Envío gratis')
        ->assertSee('Imágenes, video y publicación')
        ->assertSee('Tarifa de envío (CLP)')
        ->assertSee('Imágenes del producto')
        ->assertSee('Video del producto')
        ->assertSeeHtml('type="file" multiple')
        ->assertSeeHtml('wire:model="imagenes"')
        ->assertSeeHtml('wire:model="video"')
        ->assertSeeHtml('accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/heic,image/heif"');
});

test('guarda varias imágenes seleccionadas a la vez y respeta los espacios libres al editar', function () {
    Storage::fake('public');

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'LIVE-MULTI-IMG')
        ->set('form.nombre', 'Producto Multi Imagen')
        ->set('form.precio_compra', 1000)
        ->set('form.precio_venta', 2000)
        ->set('form.stock', 1)
        ->set('imagenes', [
            UploadedFile::fake()->image('principal.jpg'),
            UploadedFile::fake()->image('secundaria.png'),
        ])
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Producto creado correctamente.');

    $producto = Producto::where('owner_id', $this->user->getOwnerId())
        ->where('codigo', 'LIVE-MULTI-IMG')
        ->sole();

    expect($producto->imagen)->not->toBeNull();
    expect($producto->imagen2)->not->toBeNull();
    expect($producto->imagen3)->toBeNull();
    Storage::disk('public')->assertExists([$producto->imagen, $producto->imagen2]);

    $producto->forceFill([
        'imagen' => 'productos/existente-1.jpg',
        'imagen2' => null,
        'imagen3' => 'productos/existente-3.jpg',
    ])->save();
    Storage::disk('public')->put('productos/existente-1.jpg', 'img');
    Storage::disk('public')->put('productos/existente-3.jpg', 'img');

    Livewire::test(Index::class)
        ->call('editar', $producto->id)
        ->set('imagenes', [
            UploadedFile::fake()->image('nueva-1.webp'),
            UploadedFile::fake()->image('nueva-2.gif'),
        ])
        ->call('guardar')
        ->assertHasNoErrors();

    $producto->refresh();
    expect($producto->imagen)->toBe('productos/existente-1.jpg');
    expect($producto->imagen3)->toBe('productos/existente-3.jpg');
    expect($producto->imagen2)->not->toBeNull();
    expect($producto->imagen4)->not->toBeNull();
    expect($producto->imagen5)->toBeNull();
    Storage::disk('public')->assertExists([$producto->imagen2, $producto->imagen4]);
});

test('rechaza más de 5 imágenes en el modal Livewire', function () {
    Storage::fake('public');

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'LIVE-TOO-MANY-IMG')
        ->set('form.nombre', 'Producto Muchas Imágenes')
        ->set('form.precio_compra', 1000)
        ->set('form.precio_venta', 2000)
        ->set('imagenes', array_map(
            fn (int $i) => UploadedFile::fake()->image("imagen-{$i}.jpg"),
            range(1, 6),
        ))
        ->call('guardar')
        ->assertHasErrors('form.imagenes');

    expect(Producto::where('codigo', 'LIVE-TOO-MANY-IMG')->exists())->toBeFalse();
});

test('editar y ver muestran y actualizan el producto', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'codigo' => 'LIVE-002',
        'nombre' => 'Producto original',
        'descripcion' => "Descripción completa del producto.\nIncluye instrucciones de uso.",
    ]);

    Livewire::test(Index::class)
        ->assertSee('Desliza la tabla hacia los lados para ver más columnas.')
        ->assertSeeHtml('wire:click="ver('.$producto->id.')" aria-haspopup="dialog"')
        ->call('ver', $producto->id)
        ->assertSee('Detalle de producto')
        ->assertSee('Producto original')
        ->assertSeeHtml('aria-labelledby="producto-descripcion-titulo"')
        ->assertSee('Incluye instrucciones de uso.')
        ->call('cerrarDetalle')
        ->assertDontSee('Detalle de producto')
        ->set('vista', 'tarjetas')
        ->assertSeeHtml('wire:click="ver('.$producto->id.')" aria-haspopup="dialog"')
        ->call('editar', $producto->id)
        ->set('form.nombre', 'Producto editado')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Producto actualizado correctamente.');

    expect($producto->fresh()->nombre)->toBe('Producto editado');
});

test('elimina un producto desde la lista', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'codigo' => 'LIVE-003',
    ]);

    Livewire::test(Index::class)
        ->call('eliminar', $producto->id)
        ->assertSet('mensaje', 'Producto eliminado correctamente.')
        ->assertNoRedirect();

    $this->assertSoftDeleted('productos', ['id' => $producto->id]);
});

test('una acción rechaza productos de otra empresa', function () {
    $otro = User::factory()->create();
    $ajeno = Producto::factory()->create([
        'codigo' => 'LIVE-AJENO',
        'user_id' => $otro->id,
        'owner_id' => $otro->getOwnerId(),
    ]);

    expect(fn () => Livewire::test(Index::class)->call('editar', $ajeno->id))
        ->toThrow(ModelNotFoundException::class);
});

test('normaliza precios y cantidades sin decimales en moneda CLP', function () {
    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'LIVE-SIN-DECIMALES')
        ->set('form.nombre', 'Producto sin decimales')
        ->set('form.precio_compra', 1099.98)
        ->set('form.precio_venta', 1599.98)
        ->set('form.stock', 5.002)
        ->set('form.stock_minimo', 2.9)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Producto creado correctamente.');

    $producto = Producto::where('codigo', 'LIVE-SIN-DECIMALES')->sole();

    expect((float) $producto->precio_compra)->toBe(1099.0)
        ->and((float) $producto->precio_venta)->toBe(1599.0)
        ->and((float) $producto->stock_minimo)->toBe(2.0);
});

test('muestra el menú de herramientas según permisos y filtros de exportación', function () {
    $this->user->syncRoles([]);

    Livewire::test(Index::class)
        ->assertDontSee('Herramientas')
        ->assertDontSee('Exportar CSV')
        ->assertDontSee('Importar CSV o Excel');

    $this->user->givePermissionTo([
        Permission::firstOrCreate(['name' => 'comercial.productos.export']),
        Permission::firstOrCreate(['name' => 'comercial.productos.import']),
    ]);

    Livewire::test(Index::class)
        ->set('busqueda', 'termo')
        ->assertSee('Herramientas')
        ->assertSee('Exportar CSV')
        ->assertSee('Exportar Excel')
        ->assertSee('Importar CSV o Excel')
        ->assertSeeHtml('productos/export?search=termo');
});

test('muestra aviso y permite autocompletar al escanear un SKU ya registrado', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'codigo' => 'DUP-001',
        'nombre' => 'Producto Existente',
        'precio_compra' => 1500,
        'precio_venta' => 3500,
        'stock_minimo' => 5,
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->assertSeeHtml('aria-label="Escanear SKU con la cámara"')
        ->call('codigoEscaneado', 'DUP-001')
        ->assertSet('form.codigo', 'DUP-001')
        ->assertSet('skuDuplicado.id', $producto->id)
        ->assertSet('skuDuplicado.codigo', 'DUP-001')
        ->assertSet('skuDuplicado.nombre', 'Producto Existente')
        ->assertSet('form.nombre', '')
        ->assertSee('SKU ya registrado')
        ->assertSee('Producto Existente')
        ->call('autocompletarSkuDuplicado')
        ->assertSet('skuDuplicado', null)
        ->assertSet('form.nombre', 'Producto Existente')
        ->assertSet('form.precio_compra', 1500)
        ->assertSet('form.precio_venta', 3500)
        ->assertSet('form.stock_minimo', 5)
        ->assertSet('mensaje', 'Datos del SKU DUP-001 cargados.');
});

test('permite ingresar los campos manualmente al encontrar un SKU registrado', function () {
    Producto::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'codigo' => 'DUP-002',
        'nombre' => 'Producto Registrado',
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.nombre', 'Borrador manual')
        ->set('form.codigo', 'DUP-002')
        ->call('buscarCodigo')
        ->assertSet('skuDuplicado.codigo', 'DUP-002')
        ->assertSet('form.nombre', 'Borrador manual')
        ->call('ingresarSkuManualmente')
        ->assertSet('skuDuplicado', null)
        ->assertSet('form.codigo', 'DUP-002')
        ->assertSet('form.nombre', 'Borrador manual')
        ->assertDontSee('SKU ya registrado');
});

test('reutiliza datos maestros sanitizados de un SKU de otra empresa sin copiar precios ni stock', function () {
    $this->user->syncRoles([]);

    $categoriaPropia = Categoria::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'tipo' => 'producto',
        'nombre' => 'Lácteos',
        'activo' => true,
    ]);

    $otro = productosLivewireTenantUser();
    $otro->forceFill(['business_name' => 'Empresa Privada SpA'])->save();

    $categoriaAjena = Categoria::factory()->create([
        'owner_id' => $otro->getOwnerId(),
        'tipo' => 'producto',
        'nombre' => 'Lácteos',
        'activo' => true,
    ]);

    Producto::factory()->create([
        'owner_id' => $otro->getOwnerId(),
        'user_id' => $otro->id,
        'codigo' => '7804620833863',
        'nombre' => 'Leche Entera 1L',
        'marca' => 'Marca Test',
        'presentacion' => '1 L',
        'descripcion' => 'Leche de vaca. En Farmacia Sole, WhatsApp +56912345678, https://tienda.cl',
        'categoria_id' => $categoriaAjena->id,
        'precio_compra' => 950,
        'precio_venta' => 2500,
        'stock_minimo' => 4,
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', '7804620833863')
        ->assertHasNoErrors()
        ->assertSet('skuDuplicado.origen', 'catalogo')
        ->assertSet('skuDuplicado.codigo', '7804620833863')
        ->assertSet('skuDuplicado.nombre', 'Leche Entera 1L')
        ->assertSet('skuDuplicado.empresa', null)
        ->assertDontSee('Farmacia Sole')
        ->assertDontSee('Empresa Privada SpA')
        ->assertDontSee('tienda.cl')
        ->assertSee('Producto de referencia')
        ->assertSee('no realiza validación clínica automática')
        ->call('autocompletarSkuDuplicado')
        ->assertSet('skuDuplicado', null)
        ->assertSet('form.codigo', '7804620833863')
        ->assertSet('form.nombre', 'Leche Entera 1L')
        ->assertSet('form.marca', 'Marca Test')
        ->assertSet('form.presentacion', '1 L')
        ->assertSet('form.categoria_id', $categoriaPropia->id)
        ->assertSet('form.descripcion', 'Leche de vaca')
        ->assertSet('form.precio_compra', 0)
        ->assertSet('form.precio_venta', 0)
        ->assertSet('form.stock', 0)
        ->assertSet('form.stock_minimo', 0);
});

test('encuentra una variante de otra empresa y reutiliza solo los datos maestros del producto', function () {
    $this->user->syncRoles([]);

    $otro = productosLivewireTenantUser();
    $producto = Producto::factory()->create([
        'owner_id' => $otro->getOwnerId(),
        'user_id' => $otro->id,
        'codigo' => 'PADRE-777',
        'nombre' => 'Gaseosa Cola',
        'marca' => 'Cola',
        'presentacion' => '1.5 L',
        'descripcion' => 'Bebida gaseosa.',
        'precio_compra' => 800,
        'precio_venta' => 1800,
        'stock_minimo' => 6,
    ]);

    $variante = new SkuVariante;
    $variante->fill([
        'producto_id' => $producto->id,
        'sku' => '7804620833001',
        'precio_venta' => 2100,
        'precio_compra' => 900,
        'stock' => 42,
        'stock_minimo' => 3,
        'activo' => true,
    ]);
    $variante->owner_id = $otro->getOwnerId();
    $variante->save();

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', '7804620833001')
        ->assertHasNoErrors()
        ->assertSet('skuDuplicado.origen', 'catalogo')
        ->assertSet('skuDuplicado.codigo', '7804620833001')
        ->assertSet('skuDuplicado.nombre', 'Gaseosa Cola')
        ->call('autocompletarSkuDuplicado')
        ->assertSet('form.nombre', 'Gaseosa Cola')
        ->assertSet('form.marca', 'Cola')
        ->assertSet('form.presentacion', '1.5 L')
        ->assertSet('form.precio_compra', 0)
        ->assertSet('form.precio_venta', 0)
        ->assertSet('form.stock', 0);
});

test('normaliza espacios y NBSP al guardar y al escanear un SKU', function () {
    $this->user->syncRoles([]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', "SKU\u{00A0} 780\u{200B}123")
        ->set('form.nombre', 'Producto NBSP')
        ->set('form.precio_compra', 100)
        ->set('form.precio_venta', 200)
        ->call('guardar')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('productos', [
        'owner_id' => $this->user->getOwnerId(),
        'codigo' => 'SKU780123',
        'codigo_normalizado' => 'SKU780123',
    ]);

    $producto = Producto::where('codigo_normalizado', 'SKU780123')->sole();

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', "SKU\u{00A0}780\u{200B}123")
        ->assertHasNoErrors()
        ->assertSet('form.codigo', 'SKU780123')
        ->assertSet('skuDuplicado.origen', 'empresa')
        ->assertSet('skuDuplicado.id', $producto->id);
});

test('muestra la empresa de origen solo a Master o Super Admin al consultar otra empresa', function () {
    $this->user->syncRoles(['Super Admin']);

    $otro = productosLivewireTenantUser();
    $otro->forceFill(['business_name' => 'Empresa Visible Admin SpA'])->save();

    Producto::factory()->create([
        'owner_id' => $otro->getOwnerId(),
        'user_id' => $otro->id,
        'codigo' => 'ADMIN-001',
        'nombre' => 'Producto Ajeno',
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', 'ADMIN-001')
        ->assertSet('skuDuplicado.origen', 'catalogo')
        ->assertSet('skuDuplicado.empresa', 'Empresa Visible Admin SpA')
        ->assertSee('Empresa Visible Admin SpA')
        ->assertSee('visible solo para administradores');
});

test('diferencia el fallo de Open Food Facts al buscar un EAN no registrado', function () {
    $this->user->syncRoles([]);

    Http::preventStrayRequests();
    Http::fake([
        'world.openfoodfacts.org/*' => Http::response([], 503),
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', '7809999999999')
        ->assertHasErrors('form.codigo')
        ->assertSee('No se pudo consultar Open Food Facts')
        ->assertSee('completar el producto manualmente');
});

test('permite el mismo código en empresas distintas pero lo rechaza dentro de la misma empresa', function () {
    $this->user->syncRoles([]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'SHARED-001')
        ->set('form.nombre', 'Producto Empresa A')
        ->set('form.precio_compra', 100)
        ->set('form.precio_venta', 200)
        ->call('guardar')
        ->assertHasNoErrors();

    $otro = productosLivewireTenantUser();
    $this->actingAs($otro);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'shared-001')
        ->set('form.nombre', 'Producto Empresa B')
        ->set('form.precio_compra', 300)
        ->set('form.precio_venta', 400)
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Producto::withoutGlobalScopes()->where('codigo_normalizado', 'SHARED-001')->count())->toBe(2);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.codigo', 'SHARED-001')
        ->set('form.nombre', 'Duplicado')
        ->set('form.precio_compra', 100)
        ->set('form.precio_venta', 200)
        ->call('guardar')
        ->assertHasErrors('form.codigo');

    expect(Producto::withoutGlobalScopes()->where('owner_id', $otro->getOwnerId())->count())->toBe(1);
});

test('sugiere un precio orientativo anonimizado solo con muestras suficientes y sin outliers', function () {
    $this->user->syncRoles([]);

    foreach ([1000, 1100, 1200, 1300, 1400, 100000] as $indice => $precio) {
        $vendedor = productosLivewireTenantUser();
        Producto::factory()->create([
            'owner_id' => $vendedor->getOwnerId(),
            'user_id' => $vendedor->id,
            'codigo' => 'PRECIO-ORIENTATIVO',
            'nombre' => 'Producto Referencia',
            'precio_compra' => 500 + ($indice * 10),
            'precio_venta' => $precio,
        ]);
    }

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', 'PRECIO-ORIENTATIVO')
        ->assertSet('skuDuplicado.origen', 'catalogo')
        ->assertSet('precioSugerido.valor', fn ($valor): bool => (float) $valor === 1200.0)
        ->assertSet('precioSugerido.min', fn ($valor): bool => (float) $valor === 1000.0)
        ->assertSet('precioSugerido.max', fn ($valor): bool => (float) $valor === 1400.0)
        ->assertSet('precioSugerido.muestras', 5)
        ->assertSet('form.precio_venta', 0)
        ->call('aplicarPrecioSugerido')
        ->assertSet('form.precio_venta', 1200);
});

test('no sugiere precio cuando hay muy pocas empresas con el mismo SKU', function () {
    $this->user->syncRoles([]);

    foreach ([1000, 1100, 1200, 1300] as $precio) {
        $vendedor = productosLivewireTenantUser();
        Producto::factory()->create([
            'owner_id' => $vendedor->getOwnerId(),
            'user_id' => $vendedor->id,
            'codigo' => 'PRECIO-POCOS',
            'nombre' => 'Producto Referencia',
            'precio_venta' => $precio,
        ]);
    }

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', 'PRECIO-POCOS')
        ->assertSet('skuDuplicado.origen', 'catalogo')
        ->assertSet('precioSugerido', null);
});

test('importa productos desde CSV en Livewire', function () {
    $this->user->givePermissionTo(Permission::firstOrCreate(['name' => 'comercial.productos.import']));
    $csv = "Codigo,Nombre,Descripcion,Categoria,Precio Compra,Precio Venta,Stock Minimo,Stock,Unidad Medida,Activo\n";
    $csv .= 'P-LW-01,Producto Livewire Import,Desc,Cat Import,1000,2000,10,50,unidad,Si';

    Livewire::test(Index::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('productos.csv', $csv))
        ->call('importar')
        ->assertHasNoErrors()
        ->assertSet('archivo', null)
        ->assertSet('mensaje', 'Importación completada.');

    $this->assertDatabaseHas('productos', [
        'codigo' => 'P-LW-01',
        'nombre' => 'Producto Livewire Import',
        'owner_id' => $this->user->getOwnerId(),
    ]);
});
