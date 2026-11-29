<?php

use App\Livewire\Boms\Index;
use App\Models\Bom;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->user = User::factory()->create();
    foreach (['mrp.boms.viewAny', 'mrp.boms.create', 'mrp.boms.edit', 'mrp.boms.delete'] as $permiso) {
        $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $permiso]));
    }
    $this->actingAs($this->user);
});

test('la página de composiciones se abre como Livewire y expulsa a Inertia', function () {
    $this->withoutVite();

    $this->get(route('boms.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee('livewire.csp', false);

    $this->get(route('boms.index'), ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('boms.index'));
});

test('crea una composición con materiales y calcula el costo total', function () {
    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.nombre', 'BOM Prueba')
        ->set('form.tipo', 'recipe')
        ->set('form.producto_final', 'Producto final')
        ->set('form.cantidad', 2)
        ->call('agregarMaterial')
        ->set('form.materiales.0.nombre', 'Harina')
        ->set('form.materiales.0.cantidad', 3)
        ->set('form.materiales.0.costo_unitario', 100)
        ->call('actualizarMaterial', 0)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Composición creada correctamente.')
        ->assertNoRedirect();

    $this->assertDatabaseHas('boms', [
        'nombre' => 'BOM Prueba',
        'tipo' => 'recipe',
        'owner_id' => $this->user->getOwnerId(),
    ]);
    $bom = Bom::where('nombre', 'BOM Prueba')->sole();
    expect((float) $bom->materiales[0]['costo_total'])->toBe(300.0);
});

test('filtra por búsqueda, tipo y estado', function () {
    $activa = Bom::create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'nombre' => 'BOM Activa',
        'tipo' => 'kit',
        'cantidad' => 1,
        'activo' => true,
        'materiales' => [],
    ]);
    Bom::create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'nombre' => 'BOM Inactiva',
        'tipo' => 'bom',
        'cantidad' => 1,
        'activo' => false,
        'materiales' => [],
    ]);

    Livewire::test(Index::class)
        ->assertViewHas('boms', fn ($boms): bool => $boms->total() === 2)
        ->set('busqueda', 'BOM Activa')
        ->assertViewHas('boms', fn ($boms): bool => $boms->total() === 1
            && $boms->first()->id === $activa->id)
        ->set('busqueda', '')
        ->set('tipo', 'kit')
        ->assertViewHas('boms', fn ($boms): bool => $boms->total() === 1)
        ->set('tipo', '')
        ->set('activo', '0')
        ->assertViewHas('boms', fn ($boms): bool => $boms->total() === 1
            && $boms->first()->nombre === 'BOM Inactiva');
});

test('el margen vacío no rompe el listado ni el precio sugerido', function () {
    Bom::create([
        'owner_id' => $this->user->getOwnerId(),
        'nombre' => 'BOM Margen',
        'cantidad' => 1,
        'activo' => true,
        'materiales' => [['nombre' => 'Harina', 'cantidad' => 2, 'unidad' => 'kg', 'costo_unitario' => 100]],
    ]);

    Livewire::test(Index::class)
        ->set('margen', '')
        ->assertSee('BOM Margen')
        ->assertSee('Composiciones');
});

test('el lienzo permite agregar materiales, medir su uso y calcular ganancia', function () {
    Livewire::test(Index::class)
        ->set('form.nombre', 'BOM Lienzo')
        ->set('form.producto_final', 'Producto final')
        ->call('abrirCanvas')
        ->assertSet('canvasOpen', true)
        ->assertDontSee('MATERIALES DISPONIBLES')
        ->call('agregarMaterial')
        ->set('form.materiales.0.nombre', 'Harina')
        ->set('form.materiales.0.base_cantidad', 1)
        ->set('form.materiales.0.base_unidad', 'kg')
        ->set('form.materiales.0.base_costo', 1000)
        ->call('cambiarBase', 0)
        ->call('cambiarUnidad', 0, 'gr')
        ->assertSet('form.materiales.0.unidad', 'gr')
        ->assertSet('form.materiales.0.costo_unitario', 1.0)
        ->set('form.materiales.0.cantidad', 100)
        ->call('actualizarMaterial', 0)
        ->assertSet('form.materiales.0.costo_total', 100.0)
        ->set('precioFinal', 400)
        ->assertSee('Precio final')
        ->assertSee('% del precio gastado')
        ->assertSee('25,0%')
        ->assertSee('75,0%')
        ->call('moverMaterial', 0, 120, 90)
        ->assertSet('form.materiales.0.x', 120)
        ->assertSet('form.materiales.0.y', 90);
});

test('el lienzo pide el nombre de la composición y permite corregirlo antes de guardar', function () {
    Livewire::test(Index::class)
        ->call('abrirCanvas')
        ->assertSee('Nombre de la composición')
        ->call('agregarMaterial')
        ->set('form.materiales.0.nombre', 'Harina')
        ->set('form.materiales.0.base_costo', '1000')
        ->call('cambiarBase', 0)
        ->call('guardarDesdeCanvas')
        ->assertHasErrors(['form.nombre'])
        ->assertSet('canvasOpen', true)
        ->set('form.nombre', 'BOM Recuperada')
        ->call('guardarDesdeCanvas')
        ->assertHasNoErrors()
        ->assertSet('canvasOpen', false);

    $this->assertDatabaseHas('boms', ['nombre' => 'BOM Recuperada']);
});

test('guarda una composición directamente desde el lienzo', function () {
    Livewire::test(Index::class)
        ->call('abrirCanvas')
        ->set('form.nombre', 'BOM Canvas')
        ->call('agregarMaterial')
        ->set('form.materiales.0.nombre', 'Harina')
        ->set('form.materiales.0.base_cantidad', '1')
        ->set('form.materiales.0.base_unidad', 'kg')
        ->set('form.materiales.0.base_costo', '1000')
        ->call('cambiarBase', 0)
        ->call('cambiarUnidad', 0, 'gr')
        ->set('form.materiales.0.cantidad', '100')
        ->call('actualizarMaterial', 0)
        ->set('precioFinal', '400')
        ->call('guardarDesdeCanvas')
        ->assertHasNoErrors()
        ->assertSet('canvasOpen', false)
        ->assertSet('mensaje', 'Composición creada correctamente.');

    $bom = Bom::where('nombre', 'BOM Canvas')->sole();
    expect((float) $bom->materiales[0]['costo_total'])->toBe(100.0)
        ->and((float) $bom->materiales[0]['base_costo'])->toBe(1000.0)
        ->and($bom->materiales[0]['base_unidad'])->toBe('kg');
});

test('el lienzo soporta limpiar el precio final sin romper el guardado', function () {
    Livewire::test(Index::class)
        ->call('abrirCanvas')
        ->set('form.nombre', 'BOM Sin Precio')
        ->set('precioFinal', '')
        ->call('agregarMaterial')
        ->set('form.materiales.0.nombre', 'Sal')
        ->set('form.materiales.0.base_costo', '500')
        ->call('cambiarBase', 0)
        ->set('form.materiales.0.cantidad', '10')
        ->call('actualizarMaterial', 0)
        ->call('guardarDesdeCanvas')
        ->assertHasNoErrors()
        ->assertSet('canvasOpen', false);
});

test('edita, ve y elimina una composición', function () {
    $bom = Bom::create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'nombre' => 'BOM Original',
        'tipo' => 'bom',
        'cantidad' => 1,
        'activo' => true,
        'materiales' => [],
    ]);

    Livewire::test(Index::class)
        ->call('ver', $bom->id)
        ->assertSee('Detalle de composición')
        ->assertSee('BOM Original')
        ->call('cerrarDetalle')
        ->call('editar', $bom->id)
        ->set('form.nombre', 'BOM Editada')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Composición actualizada correctamente.')
        ->call('eliminar', $bom->id)
        ->assertSet('mensaje', 'Composición eliminada correctamente.')
        ->assertNoRedirect();

    $this->assertModelMissing($bom);
});

test('una acción rechaza composiciones de otra empresa', function () {
    $otro = User::factory()->create();
    $ajena = Bom::create([
        'owner_id' => $otro->getOwnerId(),
        'user_id' => $otro->id,
        'nombre' => 'BOM Ajena',
        'cantidad' => 1,
        'activo' => true,
        'materiales' => [],
    ]);

    expect(fn () => Livewire::test(Index::class)->call('editar', $ajena->id))
        ->toThrow(ModelNotFoundException::class);
});
