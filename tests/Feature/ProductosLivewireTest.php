<?php

use App\Livewire\Productos\Index;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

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

test('no considera duplicado un SKU de otra empresa', function () {
    $otro = User::factory()->create();
    Producto::factory()->create([
        'owner_id' => $otro->getOwnerId(),
        'user_id' => $otro->id,
        'codigo' => 'AJENO-001',
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->call('codigoEscaneado', 'AJENO-001')
        ->tap(function ($component) {
            dump($component->get('skuDuplicado'));
        })
        ->assertSet('skuDuplicado', null)
        ->assertHasErrors('form.codigo');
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
