<?php

use App\Events\EntregaAsignadaRepartidor;
use App\Livewire\Boms\Index as BomsIndex;
use App\Livewire\Productos\Index as ProductosIndex;
use App\Livewire\Ventas\Index;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Repartidor;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Number;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

test('ventas se abre como una página Livewire y acepta navegación desde Inertia', function () {
    $this->withoutVite();
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));

    $this->actingAs($owner)->get(route('ventas.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee('livewire.csp', false);

    $this->get(route('ventas.index'), ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('ventas.index'));
});

test('recuerda la última vista de ventas para cada usuario', function () {
    $permission = Permission::findOrCreate('ventas.ventas.viewAny');
    $usuario = User::factory()->create();
    $otroUsuario = User::factory()->create();
    $usuario->givePermissionTo($permission);
    $otroUsuario->givePermissionTo($permission);

    $this->actingAs($usuario);
    Livewire::test(Index::class)
        ->assertSet('vista', 'tabla')
        ->set('vista', 'tarjetas');

    $this->actingAs($otroUsuario);
    Livewire::test(Index::class)->assertSet('vista', 'tabla');

    $this->actingAs($usuario);
    Livewire::test(Index::class)
        ->assertSet('vista', 'tarjetas')
        ->set('vista', 'invalida')
        ->assertSet('vista', 'tarjetas')
        ->set('vista', 'tabla');

    Livewire::test(Index::class)->assertSet('vista', 'tabla');
});

test('cada listado conserva su propia vista', function () {
    $usuario = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'comercial.productos.viewAny', 'mrp.boms.viewAny'] as $permiso) {
        $usuario->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $this->actingAs($usuario);

    Livewire::test(ProductosIndex::class)->set('vista', 'tarjetas');
    Livewire::test(BomsIndex::class)->assertSet('vista', 'tabla')->set('vista', 'tarjetas');
    Livewire::test(Index::class)->assertSet('vista', 'tabla');

    Livewire::test(ProductosIndex::class)->assertSet('vista', 'tarjetas')->set('vista', 'tabla');
    Livewire::test(BomsIndex::class)->assertSet('vista', 'tarjetas');
});

test('filtra y cambia el pago en el componente sin redirigir', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'numero' => 'LOCAL-PAGADA',
        'estado' => 'pagada',
    ]);
    $otra = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'numero' => 'LOCAL-PENDIENTE',
        'estado' => 'pendiente',
    ]);
    Venta::factory()->create(['numero' => 'OTRO-NEGOCIO']);

    Livewire::test(Index::class)
        ->assertSee($venta->numero)
        ->assertDontSee('OTRO-NEGOCIO')
        ->set('busqueda', $venta->numero)
        ->assertDontSee($otra->numero)
        ->set('vista', 'tarjetas')
        ->call('cambiarEstado', $venta->id, 'pendiente')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Estado actualizado.')
        ->assertNoRedirect();

    expect($venta->fresh()->estado)->toBe('pendiente');
});

test('crea, modifica y elimina una venta desde las acciones Livewire', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'ventas.ventas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();
    $cliente = Cliente::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $almacen = Almacen::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $producto = Producto::factory()->create([
        'owner_id' => $ownerId,
        'activo' => true,
        'envase_retornable' => false,
        'precio_venta' => 1500,
    ]);

    $pagina = Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.numero_factura', 'LIVEWIRE-NUEVA')
        ->set('form.tipo_documento', 'cotizacion')
        ->set('form.currency', 'CLP')
        ->set('form.cliente_id', (string) $cliente->id)
        ->set('form.almacen_ids', [(string) $almacen->id])
        ->call('seleccionarProducto', 0, (string) $producto->id)
        ->assertSet('form.productos.0.precio_unitario', $producto->precio_venta)
        ->assertCount('form.productos', 1)
        ->assertSee('Total de la venta')
        ->assertSee(Number::currency(1500 + round(1500 * config('taxes.iva_rate')), in: 'CLP', locale: 'es_CL'))
        ->set('form.productos.0.cantidad', '2')
        ->set('form.incluye_iva', false)
        ->set('form.valor_descuento', '200')
        ->assertSee(Number::currency(2800, in: 'CLP', locale: 'es_CL'))
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta creada.')
        ->assertSet('formOpen', false)
        ->assertNoRedirect()
        ->assertSee('LIVEWIRE-NUEVA');

    $venta = Venta::where('numero', 'LIVEWIRE-NUEVA')->sole();
    expect((int) $venta->total)->toBe(2800);

    $pagina->call('ver', $venta->id)
        ->assertSee($producto->nombre)
        ->call('cerrarDetalle')
        ->call('editar', $venta->id)
        ->set('form.notas', 'Actualizada con Livewire')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta actualizada.')
        ->assertNoRedirect();

    expect($venta->fresh()->notas)->toBe('Actualizada con Livewire');

    $pagina->call('eliminar', $venta->id)->assertSet('mensaje', 'Venta eliminada.')->assertNoRedirect();
    $this->assertModelMissing($venta);
});

test('el formulario normaliza precios y cantidades a enteros en CLP', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'ventas.ventas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();
    $cliente = Cliente::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $almacen = Almacen::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $producto = Producto::factory()->create([
        'owner_id' => $ownerId,
        'activo' => true,
        'envase_retornable' => false,
        'medida_pesable' => false,
        'unidad_medida' => 'unidad',
        'precio_venta' => 1599.98,
    ]);

    Livewire::test(Index::class)
        ->call('nueva')
        ->set('form.numero_factura', 'LIVEWIRE-SIN-DECIMALES')
        ->set('form.cliente_id', (string) $cliente->id)
        ->set('form.almacen_ids', [(string) $almacen->id])
        ->set('form.productos.0.producto_id', (string) $producto->id)
        ->assertSet('form.productos.0.precio_unitario', 1599)
        ->set('form.productos.0.cantidad', 5.002)
        ->assertSet('form.productos.0.cantidad', 5)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta creada.');

    $venta = Venta::where('numero', 'LIVEWIRE-SIN-DECIMALES')->sole();
    $detalle = $venta->detalleVentas()->sole();

    expect((float) $detalle->cantidad)->toBe(5.0)
        ->and((float) $detalle->precio_unitario)->toBe(1599.0);
});

test('el formulario permite elegir efectivo o transferencia y guarda el método de pago', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'ventas.ventas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();
    $cliente = Cliente::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $almacen = Almacen::factory()->create(['owner_id' => $ownerId, 'activo' => true]);
    $producto = Producto::factory()->create([
        'owner_id' => $ownerId,
        'activo' => true,
        'envase_retornable' => false,
        'precio_venta' => 2500,
    ]);

    $pagina = Livewire::test(Index::class)
        ->call('nueva')
        ->assertSet('form.metodo_pago', 'efectivo')
        ->assertSee('Efectivo')
        ->assertSee('Transferencia')
        ->set('form.numero_factura', 'LIVEWIRE-TRANSFERENCIA')
        ->set('form.cliente_id', (string) $cliente->id)
        ->set('form.almacen_ids', [(string) $almacen->id])
        ->set('form.productos.0.producto_id', (string) $producto->id)
        ->set('form.metodo_pago', 'transferencia')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta creada.');

    $venta = Venta::where('numero', 'LIVEWIRE-TRANSFERENCIA')->sole();

    expect($venta->metodo_pago)->toBe('transferencia');

    $pagina->call('editar', $venta->id)
        ->assertSet('form.metodo_pago', 'transferencia')
        ->set('form.metodo_pago', 'efectivo')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta actualizada.');

    expect($venta->fresh()->metodo_pago)->toBe('efectivo');
});

test('una acción Livewire rechaza ventas de otra empresa', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $ajena = Venta::factory()->create(['estado' => 'pagada']);

    $this->actingAs($owner);
    $pagina = Livewire::test(Index::class);
    expect(fn () => $pagina->call('cambiarEstado', $ajena->id, 'pendiente'))
        ->toThrow(ModelNotFoundException::class);
    expect($ajena->fresh()->estado)->toBe('pagada');
});

test('envía al repartidor una venta pendiente sin salir del listado', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'flota.entregas.viewAny', 'flota.entregas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'estado' => 'pendiente',
        'delivery_recipient_name' => 'María Receptora',
        'delivery_address' => 'Avenida Central 123',
    ]);
    $repartidor = Repartidor::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'driver_type' => Repartidor::TYPE_FREELANCER,
    ]);
    Event::fake([EntregaAsignadaRepartidor::class]);
    $this->actingAs($owner);

    Livewire::test(Index::class)
        ->call('prepararEntrega', $venta->id)
        ->assertSet('envio.cliente', 'María Receptora')
        ->assertSet('envio.direccion', 'Avenida Central 123')
        ->set('envio.repartidor_id', (string) $repartidor->id)
        ->call('enviarEntrega')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Venta enviada a reparto.')
        ->assertSet('ventaEntrega', null)
        ->assertNoRedirect();

    expect($venta->fresh()->estado)->toBe('pendiente')
        ->and($venta->entrega()->sole()->pedido->repartidor_id)->toBe($repartidor->user_id);
});

test('publica una venta en la bolsa con un pago entero para el repartidor', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'flota.entregas.viewAny', 'flota.entregas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'estado' => 'pendiente',
        'delivery_address' => 'Avenida Central 123',
    ]);

    $this->actingAs($owner);
    Livewire::test(Index::class)
        ->call('prepararEntrega', $venta->id)
        ->set('envio.estado_asignacion', 'libre')
        ->assertSee('Pago al repartidor')
        ->call('enviarEntrega')
        ->assertHasErrors(['envio.ganancia_repartidor' => 'required'])
        ->set('envio.ganancia_repartidor', '1800')
        ->call('enviarEntrega')
        ->assertHasNoErrors();

    expect((float) $venta->entrega()->sole()->pedido->ganancia_repartidor)->toBe(1800.0);
});

test('una venta con el pedido en reparto ofrece consultar el estado y bloquea un segundo envío', function (string $estadoReparto) {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'flota.entregas.viewAny', 'flota.entregas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $pedido = Pedido::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'user_id' => $owner->id,
        'estado' => 'preparando',
        'pool_entrada_at' => now(),
        'repartidor_id' => $estadoReparto === 'Asignado' ? User::factory()->create()->id : null,
    ]);
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'numero' => 'V-'.$pedido->numero_pedido,
        'estado' => 'pagada',
    ]);

    $this->actingAs($owner);
    Livewire::test(Index::class)
        ->assertSee('Ver estado del reparto')
        ->assertDontSee('Enviar a reparto')
        ->call('ver', $venta->id)
        ->assertSee('Estado del reparto')
        ->assertSee($estadoReparto)
        ->assertSee($pedido->numero_pedido)
        ->call('prepararEntrega', $venta->id)
        ->assertStatus(409);
})->with(['En el pool', 'Asignado']);

test('precarga destinatario y dirección del pedido de marketplace en el modal de reparto', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'flota.entregas.viewAny', 'flota.entregas.create'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }

    $pedido = Pedido::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'user_id' => $owner->id,
        'numero_pedido' => 'PED-20261205-TEST1',
        'nombre_cliente' => 'Destinatario Marketplace',
        'telefono_cliente' => '+56911112222',
        'direccion_cliente' => 'Calle Comercio 456, Santiago',
    ]);

    $cliente = Cliente::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'user_id' => $owner->id,
        'nombre' => 'Cliente general',
        'direccion' => null,
    ]);

    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'cliente_id' => $cliente->id,
        'estado' => 'pendiente',
        'numero' => 'VMT-20261205-TEST1',
        'notas' => 'Originado desde Pedido Marketplace #PED-20261205-TEST1.',
    ]);

    $this->actingAs($owner);

    Livewire::test(Index::class)
        ->call('prepararEntrega', $venta->id)
        ->assertSet('envio.cliente', 'Destinatario Marketplace')
        ->assertSet('envio.direccion', 'Calle Comercio 456, Santiago');
});

test('importa un CSV y actualiza el listado sin redirigir', function () {
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'ventas.ventas.import'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $ownerId = $owner->getOwnerId();
    Cliente::factory()->create(['owner_id' => $ownerId, 'email' => 'cliente@example.test']);
    Producto::factory()->create(['owner_id' => $ownerId, 'nombre' => 'Producto CSV']);
    $this->actingAs($owner);

    $archivo = UploadedFile::fake()->createWithContent('ventas.csv', implode("\n", [
        'Numero;Fecha;Cliente_Email;Estado;Item_Descripcion;Item_Cantidad;Item_Precio;Subtotal;IVA;Total;Notas',
        'LIVEWIRE-CSV;2026-11-26;cliente@example.test;pendiente;Producto CSV;1;1000;1000;190;1190;Importada',
    ]));

    Livewire::test(Index::class)
        ->set('archivo', $archivo)
        ->call('importar')
        ->assertHasNoErrors()
        ->assertSet('archivo', null)
        ->assertSee('LIVEWIRE-CSV')
        ->assertNoRedirect();
});

test('el detalle de la venta muestra los datos completos del cliente y del documento', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();

    $cliente = Cliente::factory()->create([
        'owner_id' => $ownerId,
        'nombre' => 'Cliente Detalle',
        'rut' => '12.345.678-9',
        'email' => 'cliente@detalle.test',
        'telefono' => '+56 9 1111 2222',
    ]);
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $ownerId,
        'cliente_id' => $cliente->id,
        'numero' => 'DETALLE-COMPLETO',
        'estado' => 'pagada',
        'tipo_documento' => 'boleta',
        'metodo_pago' => 'tarjeta',
        'notas' => 'Notas del detalle',
    ]);

    Livewire::test(Index::class)
        ->call('ver', $venta->id)
        ->assertSee('DETALLE-COMPLETO')
        ->assertSee('Cliente Detalle')
        ->assertSee('12.345.678-9')
        ->assertSee('cliente@detalle.test')
        ->assertSee('Boleta electrónica')
        ->assertSee('tarjeta')
        ->assertSee('Notas del detalle');
});

test('el listado separa las ventas pagadas de las no pagadas', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();

    $pagada = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $ownerId,
        'numero' => 'PAGADA-SEP',
        'estado' => 'pagada',
    ]);
    $pendiente = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $ownerId,
        'numero' => 'PENDIENTE-SEP',
        'estado' => 'pendiente',
    ]);

    Livewire::test(Index::class)
        ->assertViewHas('grupos', function (array $grupos) use ($pagada, $pendiente): bool {
            $idsPagadas = $grupos['pagadas']->pluck('id');
            $idsNoPagadas = $grupos['no-pagadas']->pluck('id');

            return $idsPagadas->contains($pagada->id)
                && ! $idsPagadas->contains($pendiente->id)
                && $idsNoPagadas->contains($pendiente->id)
                && ! $idsNoPagadas->contains($pagada->id);
        })
        ->assertSee('Pagadas')
        ->assertSee('No pagadas')
        ->set('vista', 'tarjetas')
        ->assertSee('PAGADA-SEP')
        ->assertSee('PENDIENTE-SEP');
});

test('el listado ofrece pdf formal sii, informal y ticket térmico para cada venta', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);

    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'numero' => 'PDF-OPCIONES',
        'estado' => 'pendiente',
    ]);

    Livewire::test(Index::class)
        ->assertSee('PDF formal SII')
        ->assertSee('PDF informal')
        ->assertSee(route('ventas.download', $venta), false)
        ->assertSee(route('ventas.download-informal', $venta), false)
        ->assertSee(route('ventas.ticket', $venta), false)
        ->assertSee(route('ventas.ticket-escpos', $venta), false)
        ->assertSee('data-ticket-termico', false)
        ->assertSee('data-ticket-printer="CY-BX58D-9B09"', false)
        ->assertSee('Ticket térmico');
});

test('ventas oculta el menu de herramientas sin permisos de exportar o importar', function () {
    User::factory()->create();
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);

    Livewire::test(Index::class)
        ->assertDontSee('Herramientas')
        ->assertDontSee('Exportar CSV')
        ->assertDontSee('Importar CSV o Excel');
});

test('ventas muestra exportar e importar en el menu de herramientas segun permisos y filtros', function () {
    User::factory()->create();
    $owner = User::factory()->create();
    foreach (['ventas.ventas.viewAny', 'ventas.ventas.export', 'ventas.ventas.import'] as $permiso) {
        $owner->givePermissionTo(Permission::findOrCreate($permiso));
    }
    $this->actingAs($owner);

    Livewire::test(Index::class)
        ->set('busqueda', 'ABC123')
        ->assertSee('Herramientas')
        ->assertSee('Exportar CSV')
        ->assertSee('Exportar Excel')
        ->assertSee('Importar CSV o Excel')
        ->assertSee('busqueda=ABC123');
});

test('muestra gráficos de métricas actuales y proyección de ventas', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();

    $montosPorMes = [
        '2026-07-10' => 1000,
        '2026-08-10' => 2000,
        '2026-09-10' => 3000,
        '2026-10-10' => 4000,
        '2026-11-10' => 5000,
        '2026-12-10' => 6000,
    ];
    foreach ($montosPorMes as $fecha => $total) {
        Venta::factory()->for($owner, 'user')->create([
            'owner_id' => $ownerId,
            'fecha' => $fecha,
            'total' => $total,
            'estado' => 'pagada',
        ]);
    }

    Livewire::test(Index::class)
        ->assertSee('Métricas de ventas')
        ->assertSee('Métricas actuales')
        ->assertSee('Métricas a proyección')
        ->assertSee('01/2027')
        ->assertSee('07/2026')
        ->assertViewHas('metricas', function (array $metricas): bool {
            $actuales = collect($metricas['actuales']);
            $proyeccion = collect($metricas['proyeccion']);

            return $actuales->pluck('label')->all() === ['07/2026', '08/2026', '09/2026', '10/2026', '11/2026', '12/2026']
                && (float) $actuales->last()['monto'] === 6000.0
                && (int) $actuales->last()['cantidad'] === 1
                && (float) $actuales->last()['pagado'] === 6000.0
                && $proyeccion->pluck('label')->all() === ['01/2027', '02/2027', '03/2027']
                && $proyeccion->pluck('monto')->map(fn ($monto): float => round((float) $monto, 2))->all() === [7000.0, 8000.0, 9000.0]
                && round($metricas['resumen']['total_proyectado'], 2) === 24000.0
                && round($metricas['resumen']['variacion_actual'], 2) === 20.0
                && round($metricas['resumen']['variacion_proyectada'], 2) === 16.67;
        });
});

test('la proyección de ventas queda en cero cuando no hay ventas', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);

    Livewire::test(Index::class)
        ->set('periodo', 'dia')
        ->assertSee('Aún no hay ventas registradas')
        ->assertViewHas('metricas', function (array $metricas): bool {
            return collect($metricas['proyeccion'])->every(fn (array $punto): bool => (float) $punto['monto'] === 0.0)
                && $metricas['resumen']['variacion_proyectada'] === null
                && collect($metricas['actuales'])->last()['label'] === '15/12';
        });
});
