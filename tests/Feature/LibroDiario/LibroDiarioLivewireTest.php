<?php

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Exports\LibroDiario\MovimientosFinancierosExport;
use App\Livewire\LibroDiario\Consejos\Index as ConsejosIndex;
use App\Livewire\LibroDiario\Graficos\Index as GraficosIndex;
use App\Livewire\LibroDiario\Metas\Index as MetasIndex;
use App\Livewire\LibroDiario\Movimientos\Index as MovimientosIndex;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Feature\LibroDiario\LibroDiarioFixtures;

beforeEach(function () {
    $this->actor = LibroDiarioFixtures::usuarioRegular();
    $this->otro = LibroDiarioFixtures::usuarioRegular();
});

test('las páginas web de Libro Diario renderizan Livewire y expulsan peticiones Inertia', function () {
    $this->withoutVite();
    $this->actingAs($this->actor);

    $paginas = [
        'libro-diario.movimientos.index' => [MovimientosIndex::class, 'Movimientos'],
        'libro-diario.metas.index' => [MetasIndex::class, 'Metas Financieras'],
        'libro-diario.graficos.index' => [GraficosIndex::class, 'Gráficos y Reportes'],
        'libro-diario.consejos.index' => [ConsejosIndex::class, 'Consejos de Administración'],
    ];

    foreach ($paginas as $ruta => [$componente, $titulo]) {
        $this->get(route($ruta))
            ->assertOk()
            ->assertSeeLivewire($componente)
            ->assertSee($titulo);

        $this->get(route($ruta), ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route($ruta));
    }
});

test('las rutas web exigen autenticación y el permiso del módulo', function () {
    $this->get(route('libro-diario.movimientos.index'))->assertRedirect(route('login'));

    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $this->actingAs($sinPermisos);

    $this->get(route('libro-diario.movimientos.index'))->assertForbidden();
    $this->get(route('libro-diario.metas.index'))->assertForbidden();
    $this->get(route('libro-diario.graficos.index'))->assertForbidden();
    $this->get(route('libro-diario.consejos.index'))->assertForbidden();
});

test('movimientos Livewire crea, valida, edita, filtra y elimina', function () {
    $this->actingAs($this->actor);

    Livewire::test(MovimientosIndex::class)
        ->call('nuevo')
        ->assertSet('formulario', true)
        ->set('form.tipo', TipoMovimiento::Gasto->value)
        ->set('form.monto', 0)
        ->set('form.categoria', '')
        ->set('form.fecha', 'fecha-invalida')
        ->call('guardar')
        ->assertHasErrors(['form.monto', 'form.categoria', 'form.fecha'])
        ->set('form.tipo', TipoMovimiento::Ingreso->value)
        ->set('form.monto', 250000)
        ->set('form.fecha', '2026-12-15')
        ->set('form.categoria', 'Ventas')
        ->set('form.metodo_pago', 'Transferencia')
        ->set('form.referencia', 'F-100')
        ->set('form.nota', 'Venta de prueba')
        ->set('form.estado', EstadoMovimiento::Confirmado->value)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('formulario', false)
        ->assertSet('mensaje', 'Movimiento registrado correctamente.');

    $movimiento = MovimientoFinanciero::withoutGlobalScopes()->sole();
    expect($movimiento->owner_id)->toBe($this->actor->getOwnerId())
        ->and($movimiento->monto)->toBe(250000)
        ->and($movimiento->tipo)->toBe(TipoMovimiento::Ingreso)
        ->and($movimiento->fecha->toDateString())->toBe('2026-12-15');

    $this->actingAs($this->otro);
    $ajeno = MovimientoFinanciero::factory()->gasto()->delOwner($this->otro)->create([
        'monto' => 77777,
        'fecha' => '2026-12-16',
        'categoria' => 'Ajeno',
    ]);

    $this->actingAs($this->actor);

    Livewire::test(MovimientosIndex::class)
        ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 1)
        ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['ingresos'] === 250000
            && $resumen['salidas_totales'] === 0)
        ->set('tipo', TipoMovimiento::Gasto->value)
        ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 0)
        ->set('tipo', '')
        ->set('desde', '2026-12-16')
        ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 0)
        ->call('limpiarFiltros')
        ->set('busqueda', 'F-100')
        ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 1)
        ->call('limpiarFiltros')
        ->set('categoria', 'Ventas')
        ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 1)
        ->call('limpiarFiltros')
        ->call('editar', $movimiento->id)
        ->assertSet('editando', $movimiento->id)
        ->assertSet('formulario', true)
        ->set('form.monto', 300000)
        ->set('form.estado', EstadoMovimiento::Pendiente->value)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Movimiento actualizado correctamente.');

    expect($movimiento->fresh()->monto)->toBe(300000)
        ->and($movimiento->fresh()->estado)->toBe(EstadoMovimiento::Pendiente);

    Livewire::test(MovimientosIndex::class)
        ->call('eliminar', $movimiento->id)
        ->assertSet('mensaje', 'Movimiento eliminado correctamente.');

    expect(MovimientoFinanciero::withoutGlobalScopes()->find($movimiento->id))->toBeNull()
        ->and(MovimientoFinanciero::withoutGlobalScopes()->find($ajeno->id))->not->toBeNull();
});

test('movimientos Livewire aplica autorización y aislamiento por tenant', function () {
    $soloLectura = LibroDiarioFixtures::usuarioRegular(['libro-diario.movimientos.viewAny']);
    $this->actingAs($soloLectura);

    Livewire::test(MovimientosIndex::class)->assertSuccessful();
    Livewire::test(MovimientosIndex::class)->call('nuevo')->assertForbidden();

    $ajeno = MovimientoFinanciero::factory()->ingreso()->delOwner($this->otro)->create();

    $this->actingAs($this->actor);

    expect(fn () => Livewire::test(MovimientosIndex::class)->call('editar', $ajeno->id))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::test(MovimientosIndex::class)->call('eliminar', $ajeno->id))
        ->toThrow(ModelNotFoundException::class);

    $sinVer = LibroDiarioFixtures::usuarioRegular([]);
    $this->actingAs($sinVer);
    Livewire::test(MovimientosIndex::class)->assertForbidden();
});

test('metas Livewire crea, valida, edita, filtra y registra aportes manuales y vinculados', function () {
    $this->actingAs($this->actor);

    CarbonImmutable::setTestNow('2026-12-27 12:00:00');

    Livewire::test(MetasIndex::class)
        ->call('nuevo')
        ->assertSet('formulario', true)
        ->set('form.nombre', '')
        ->set('form.monto_objetivo', 0)
        ->set('form.fecha_limite', '')
        ->call('guardar')
        ->assertHasErrors(['form.nombre', 'form.monto_objetivo', 'form.fecha_limite'])
        ->set('form.nombre', 'Fondo de emergencia')
        ->set('form.monto_objetivo', 1000000)
        ->set('form.fecha_limite', '2027-01-26')
        ->set('form.prioridad', PrioridadMeta::Alta->value)
        ->set('form.categoria', 'Ahorro')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Meta financiera creada correctamente.');

    $meta = MetaFinanciera::withoutGlobalScopes()->sole();
    expect($meta->owner_id)->toBe($this->actor->getOwnerId())
        ->and($meta->nombre)->toBe('Fondo de emergencia')
        ->and($meta->prioridad)->toBe(PrioridadMeta::Alta)
        ->and($meta->categoria)->toBe('Ahorro');

    Livewire::test(MetasIndex::class)
        ->assertSee('Fondo de emergencia')
        ->set('busqueda', 'emergencia')
        ->assertViewHas('metas', fn ($metas): bool => $metas->total() === 1)
        ->set('busqueda', '')
        ->set('prioridad', PrioridadMeta::Baja->value)
        ->assertViewHas('metas', fn ($metas): bool => $metas->total() === 0)
        ->call('limpiarFiltros')
        ->set('estadoFiltro', 'vencida')
        ->assertViewHas('metas', fn ($metas): bool => $metas->total() === 0)
        ->call('limpiarFiltros')
        ->call('editar', $meta->id)
        ->set('form.nombre', 'Fondo de emergencia 2027')
        ->set('form.monto_objetivo', 1200000)
        ->set('form.prioridad', PrioridadMeta::Media->value)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSet('mensaje', 'Meta financiera actualizada correctamente.');

    expect($meta->fresh()->nombre)->toBe('Fondo de emergencia 2027')
        ->and($meta->fresh()->monto_objetivo)->toBe(1200000);

    $ingreso = MovimientoFinanciero::factory()->ingreso()->delOwner($this->actor)->create([
        'monto' => 150000,
        'fecha' => '2026-12-20',
        'categoria' => 'Ventas',
        'referencia' => 'Ingreso vinculable',
    ]);

    $componente = Livewire::test(MetasIndex::class)
        ->call('abrirAportes', $meta->id)
        ->assertSet('aportesMetaId', $meta->id)
        ->set('aporteMonto', '0')
        ->set('aporteFecha', '')
        ->call('guardarAporte')
        ->assertHasErrors(['aporteMonto', 'aporteFecha'])
        ->set('aporteMonto', 50000)
        ->set('aporteFecha', '2026-12-10')
        ->set('aporteNota', 'Aporte manual')
        ->call('guardarAporte')
        ->assertHasNoErrors()
        ->assertSet('aportesMetaId', null)
        ->assertSet('mensaje', 'Aporte registrado correctamente.');

    expect(AporteMeta::withoutGlobalScopes()->count())->toBe(1);
    $manual = AporteMeta::withoutGlobalScopes()->first();
    expect($manual->movimiento_id)->toBeNull()
        ->and($manual->monto)->toBe(50000)
        ->and($manual->fecha->toDateString())->toBe('2026-12-10');

    $componente->call('abrirAportes', $meta->id)
        ->set('aporteMovimientoId', (string) $ingreso->id)
        ->call('guardarAporte')
        ->assertHasNoErrors()
        ->assertSet('aportesMetaId', null);

    $vinculado = AporteMeta::withoutGlobalScopes()->where('movimiento_id', $ingreso->id)->sole();
    expect($vinculado->monto)->toBe(150000)
        ->and($vinculado->fecha->toDateString())->toBe('2026-12-20')
        ->and(MovimientoFinanciero::withoutGlobalScopes()->count())->toBe(1);

    Livewire::test(MetasIndex::class)
        ->call('abrirAportes', $meta->id)
        ->assertSee('Aporte manual')
        ->call('eliminarAporte', $manual->id)
        ->assertSet('mensaje', 'Aporte eliminado correctamente.');

    expect(AporteMeta::withoutGlobalScopes()->find($manual->id))->toBeNull();

    Livewire::test(MetasIndex::class)
        ->call('eliminarMeta', $meta->id)
        ->assertSet('mensaje', 'Meta financiera eliminada correctamente.');

    expect(MetaFinanciera::withoutGlobalScopes()->find($meta->id))->toBeNull()
        ->and(AporteMeta::withoutGlobalScopes()->count())->toBe(0);

    CarbonImmutable::setTestNow();
});

test('metas Livewire aplica autorización, validaciones de aportes y aislamiento por tenant', function () {
    $soloLectura = LibroDiarioFixtures::usuarioRegular([
        'libro-diario.metas.viewAny',
        'libro-diario.metas.view',
    ]);
    $this->actingAs($soloLectura);

    Livewire::test(MetasIndex::class)->assertSuccessful();
    Livewire::test(MetasIndex::class)->call('nuevo')->assertForbidden();
    Livewire::test(MetasIndex::class)->call('editar', 1)->assertForbidden();
    Livewire::test(MetasIndex::class)->call('eliminarMeta', 1)->assertForbidden();
    Livewire::test(MetasIndex::class)->call('guardarAporte')->assertForbidden();
    Livewire::test(MetasIndex::class)->call('eliminarAporte', 1)->assertForbidden();

    $metaAjena = MetaFinanciera::factory()->delOwner($this->otro)->create();
    $aporteAjeno = AporteMeta::factory()->delOwner($this->otro)->create([
        'meta_id' => $metaAjena->id,
    ]);

    $this->actingAs($this->actor);
    $meta = MetaFinanciera::factory()->delOwner($this->actor)->create();
    $egreso = MovimientoFinanciero::factory()->egreso()->delOwner($this->actor)->create();

    expect(fn () => Livewire::test(MetasIndex::class)->call('abrirAportes', $metaAjena->id))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::test(MetasIndex::class)->call('editar', $metaAjena->id))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::test(MetasIndex::class)->call('eliminarMeta', $metaAjena->id))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => Livewire::test(MetasIndex::class)->call('eliminarAporte', $aporteAjeno->id))
        ->toThrow(ModelNotFoundException::class);

    Livewire::test(MetasIndex::class)
        ->call('abrirAportes', $meta->id)
        ->set('aporteMovimientoId', (string) $egreso->id)
        ->call('guardarAporte')
        ->assertHasErrors(['aporteMovimientoId']);

    expect(AporteMeta::withoutGlobalScopes()->count())->toBe(1)
        ->and($aporteAjeno->fresh()->exists)->toBeTrue();
});

test('gráficos Livewire renderiza reportes, presets, fallback numérico y límites de rango', function () {
    CarbonImmutable::setTestNow('2026-12-27 12:00:00');
    $this->actingAs($this->actor);

    MovimientoFinanciero::factory()->ingreso()->delOwner($this->actor)->create([
        'monto' => 500000,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($this->actor)->create([
        'monto' => 120000,
        'fecha' => '2026-12-12',
        'categoria' => 'Insumos',
    ]);
    MetaFinanciera::factory()->delOwner($this->actor)->create([
        'nombre' => 'Meta visible',
        'monto_objetivo' => 1000000,
        'fecha_limite' => '2027-01-31',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($this->otro)->create([
        'monto' => 9999999,
        'fecha' => '2026-12-10',
    ]);

    $componente = Livewire::test(GraficosIndex::class)
        ->assertSet('desde', '2026-11-28')
        ->assertSet('hasta', '2026-12-27')
        ->assertSet('agrupacion', 'dia')
        ->assertSee('Flujo de caja')
        ->assertSee('Salidas por categoría')
        ->assertSee('Avance de metas')
        ->assertSee('Meta visible')
        ->assertSee('Ver datos numéricos del flujo de caja')
        ->assertSee('Ver datos numéricos por categoría')
        ->assertViewHas('reporte', function (array $reporte): bool {
            return $reporte['resumen']['ingresos'] === 500000
                && $reporte['resumen']['salidas_totales'] === 120000
                && $reporte['flujo_caja']['items'] !== []
                && $reporte['categorias']['total'] === 120000
                && $reporte['metas']['items'][0]['nombre'] === 'Meta visible';
        });

    $componente->call('preset7')
        ->assertSet('desde', '2026-12-21')
        ->assertSet('hasta', '2026-12-27')
        ->call('presetMesActual')
        ->assertSet('desde', '2026-12-01')
        ->assertSet('hasta', '2026-12-31')
        ->call('presetMesAnterior')
        ->assertSet('desde', '2026-11-01')
        ->assertSet('hasta', '2026-11-30')
        ->set('agrupacion', 'semana')
        ->assertViewHas('reporte', fn (array $reporte): bool => $reporte['flujo_caja']['agrupacion'] === 'semana')
        ->set('agrupacion', 'invalida')
        ->assertViewHas('reporte', fn (array $reporte): bool => $reporte['flujo_caja']['agrupacion'] === 'dia')
        ->set('desde', '2026-12-31')
        ->assertSet('desde', '2026-11-30')
        ->assertSet('hasta', '2026-12-31')
        ->set('desde', '2020-01-01')
        ->assertSet('desde', '2025-12-30')
        ->assertSet('hasta', '2026-12-31');

    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $this->actingAs($sinPermisos);
    Livewire::test(GraficosIndex::class)->assertForbidden();

    CarbonImmutable::setTestNow();
});

test('consejos Livewire muestra estado vacío, recomendaciones y exige permiso', function () {
    CarbonImmutable::setTestNow('2026-12-27 12:00:00');
    $this->actingAs($this->actor);

    Livewire::test(ConsejosIndex::class)
        ->assertSee('Consejos de Administración')
        ->assertSee('Comienza tu libro diario')
        ->assertSee('Últimos 30 días')
        ->assertSee('Sin cambio');

    MovimientoFinanciero::factory()->ingreso()->delOwner($this->actor)->create([
        'monto' => 100000,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($this->actor)->create([
        'monto' => 200000,
        'fecha' => '2026-12-11',
        'categoria' => 'Insumos',
    ]);
    MetaFinanciera::factory()->delOwner($this->actor)->create([
        'nombre' => 'Meta vencida',
        'monto_objetivo' => 100000,
        'fecha_limite' => '2026-12-20',
    ]);

    Livewire::test(ConsejosIndex::class)
        ->assertSee('Tus salidas superan a tus ingresos')
        ->assertSee('Meta vencida')
        ->assertSee('Revisar meta')
        ->assertSee('Revisar movimientos')
        ->assertSee('Sin base anterior');

    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $this->actingAs($sinPermisos);
    Livewire::test(ConsejosIndex::class)->assertForbidden();

    CarbonImmutable::setTestNow();
});

test('exportaciones CSV y Excel respetan tenant, filtros y permiso de exportación', function () {
    $this->actingAs($this->actor);

    MovimientoFinanciero::factory()->ingreso()->delOwner($this->actor)->create([
        'monto' => 100000,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
        'referencia' => 'PROPIO-EXPORT',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($this->actor)->create([
        'monto' => 40000,
        'fecha' => '2026-12-11',
        'categoria' => 'Insumos',
        'referencia' => 'GASTO-EXPORT',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($this->otro)->create([
        'monto' => 999999,
        'fecha' => '2026-12-10',
        'referencia' => 'AJENO-EXPORT',
    ]);

    $csv = Excel::raw(new MovimientosFinancierosExport, ExcelFormat::CSV);
    expect($csv)
        ->toContain('PROPIO-EXPORT')
        ->toContain('GASTO-EXPORT')
        ->not->toContain('AJENO-EXPORT');

    $filtrado = Excel::raw(new MovimientosFinancierosExport(['tipo' => 'gasto']), ExcelFormat::CSV);
    expect($filtrado)
        ->toContain('GASTO-EXPORT')
        ->not->toContain('PROPIO-EXPORT')
        ->not->toContain('AJENO-EXPORT');

    $this->get(route('libro-diario.movimientos.export'))
        ->assertOk()
        ->assertDownload();

    $this->get(route('libro-diario.movimientos.exportExcel'))
        ->assertOk()
        ->assertDownload();

    $soloLectura = LibroDiarioFixtures::usuarioRegular(['libro-diario.movimientos.viewAny']);
    $this->actingAs($soloLectura);
    $this->get(route('libro-diario.movimientos.export'))->assertForbidden();
    $this->get(route('libro-diario.movimientos.exportExcel'))->assertForbidden();
});
