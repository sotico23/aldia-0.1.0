<?php

use App\Livewire\Boms\Index;
use App\Models\Bom;
use App\Models\Producto;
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

test('el lienzo convierte medidas y calcula el costo del material arrastrado', function () {
    $producto = Producto::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'user_id' => $this->user->id,
        'nombre' => 'Harina especial',
        'precio_compra' => 5000,
        'precio_venta' => 7000,
        'unidad_medida' => 'kg',
        'activo' => true,
    ]);

    Livewire::test(Index::class)
        ->call('abrirCanvas')
        ->assertSet('canvasOpen', true)
        ->assertViewHas('materialesDisponibles', fn ($materiales): bool => $materiales->contains('id', $producto->id))
        ->call('agregarMaterialProducto', $producto->id)
        ->assertSet('form.materiales.0.nombre', 'Harina especial')
        ->assertSet('form.materiales.0.unidad', 'kg')
        ->assertSet('form.materiales.0.costo_unitario', 5000.0)
        ->call('cambiarUnidad', 0, 'gr')
        ->assertSet('form.materiales.0.unidad', 'gr')
        ->assertSet('form.materiales.0.costo_unitario', 5.0)
        ->set('form.materiales.0.cantidad', 200)
        ->call('actualizarMaterial', 0)
        ->assertSet('form.materiales.0.costo_total', 1000.0)
        ->call('moverMaterial', 0, 120, 90)
        ->assertSet('form.materiales.0.x', 120)
        ->assertSet('form.materiales.0.y', 90);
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
