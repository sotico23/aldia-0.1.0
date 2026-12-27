<?php

use App\Enums\LibroDiario\EstadoMeta;
use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Services\LibroDiario\CalcularProgresoMeta;
use App\Services\LibroDiario\GenerarConsejosAdministracion;
use App\Services\LibroDiario\ReporteLibroDiarioService;
use App\Services\LibroDiario\ResumenMovimientosService;
use Carbon\CarbonImmutable;
use Tests\Feature\LibroDiario\LibroDiarioFixtures;

test('el resumen y los filtros de movimientos consideran solo confirmados y el tenant', function () {
    [$actor, $otro] = [LibroDiarioFixtures::usuarioRegular(), LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(ResumenMovimientosService::class);
    $ownerId = $actor->getOwnerId();

    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 200000,
        'fecha' => '2026-12-01',
        'categoria' => 'Ventas',
        'metodo_pago' => 'Transferencia',
        'nota' => 'Pago cliente A',
    ]);
    MovimientoFinanciero::factory()->egreso()->delOwner($actor)->create([
        'monto' => 50000,
        'fecha' => '2026-12-02',
        'categoria' => 'Proveedores',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 20000,
        'fecha' => '2026-12-03',
        'categoria' => 'Insumos',
    ]);
    MovimientoFinanciero::factory()->pago()->delOwner($actor)->create([
        'monto' => 30000,
        'fecha' => '2026-12-04',
        'categoria' => 'Servicios',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create([
        'monto' => 999999,
        'fecha' => '2026-12-02',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create([
        'monto' => 5000000,
        'fecha' => '2026-12-02',
        'categoria' => 'Ventas',
    ]);

    $resumen = $servicio->resumen($ownerId, []);

    expect($resumen)->toMatchArray([
        'ingresos' => 200000,
        'egresos' => 50000,
        'gastos' => 20000,
        'pagos' => 30000,
        'salidas_totales' => 100000,
        'saldo_neto' => 100000,
        'cantidad' => 4,
    ]);

    $resumenFiltrado = $servicio->resumen($ownerId, [
        'desde' => '2026-12-02',
        'hasta' => '2026-12-03',
        'estado' => EstadoMovimiento::Pendiente->value,
    ]);

    expect($resumenFiltrado['ingresos'])->toBe(0)
        ->and($resumenFiltrado['salidas_totales'])->toBe(70000)
        ->and($resumenFiltrado['saldo_neto'])->toBe(-70000)
        ->and($resumenFiltrado['cantidad'])->toBe(2);

    $busqueda = $servicio->query($ownerId, ['search' => 'cliente A'])->get();
    expect($busqueda)->toHaveCount(1)
        ->and($busqueda->first()->monto)->toBe(200000);

    $porCategoria = $servicio->query($ownerId, ['categoria' => 'Insumos'])->get();
    expect($porCategoria)->toHaveCount(1)
        ->and($porCategoria->first()->tipo)->toBe(TipoMovimiento::Gasto);

    expect($servicio->categorias($ownerId))->toBe([
        'Insumos',
        'Proveedores',
        'Servicios',
        'Ventas',
    ]);
});

test('calcular progreso de meta cubre en curso, completada, vencida y avance sobre 100', function () {
    [$actor] = [LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(CalcularProgresoMeta::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    $meta = MetaFinanciera::factory()->delOwner($actor)->create([
        'monto_objetivo' => 1000000,
        'fecha_limite' => '2027-01-06',
        'prioridad' => PrioridadMeta::Alta,
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $meta->id,
        'monto' => 250000,
        'fecha' => '2026-12-01',
    ]);
    $meta->load('aportes');

    $progreso = $servicio->calcular($meta, $hoy);

    expect($progreso['monto_objetivo'])->toBe(1000000)
        ->and($progreso['monto_aportado'])->toBe(250000)
        ->and($progreso['monto_restante'])->toBe(750000)
        ->and($progreso['porcentaje_avance'])->toBe(25.0)
        ->and($progreso['porcentaje_real'])->toBe(25.0)
        ->and($progreso['dias_restantes'])->toBe(10)
        ->and($progreso['estado'])->toBe(EstadoMeta::EnCurso)
        ->and($progreso['estado_label'])->toBe('En curso')
        ->and($progreso['ritmo_sugerido'])->toBe([
            'diario' => 75000,
            'semanal' => 525000,
            'mensual' => 2250000,
        ]);

    $completada = MetaFinanciera::factory()->delOwner($actor)->create([
        'monto_objetivo' => 100000,
        'fecha_limite' => '2027-01-06',
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $completada->id,
        'monto' => 110000,
        'fecha' => '2026-12-02',
    ]);
    $completada->load('aportes');

    $progresoCompletada = $servicio->calcular($completada, $hoy);

    expect($progresoCompletada['porcentaje_avance'])->toBe(100.0)
        ->and($progresoCompletada['porcentaje_real'])->toBe(110.0)
        ->and($progresoCompletada['monto_restante'])->toBe(0)
        ->and($progresoCompletada['estado'])->toBe(EstadoMeta::Completada)
        ->and($progresoCompletada['ritmo_sugerido'])->toBe(['diario' => 0, 'semanal' => 0, 'mensual' => 0]);

    $vencida = MetaFinanciera::factory()->delOwner($actor)->create([
        'monto_objetivo' => 500000,
        'fecha_limite' => '2026-12-26',
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $vencida->id,
        'monto' => 100000,
        'fecha' => '2026-12-01',
    ]);
    $vencida->load('aportes');

    $progresoVencida = $servicio->calcular($vencida, $hoy);

    expect($progresoVencida['estado'])->toBe(EstadoMeta::Vencida)
        ->and($progresoVencida['dias_restantes'])->toBe(-1)
        ->and($progresoVencida['ritmo_sugerido'])->toBeNull()
        ->and($progresoVencida['monto_restante'])->toBe(400000);

    $hoyMismo = MetaFinanciera::factory()->delOwner($actor)->create([
        'monto_objetivo' => 30000,
        'fecha_limite' => '2026-12-27',
    ]);
    $hoyMismo->load('aportes');

    $progresoHoy = $servicio->calcular($hoyMismo, $hoy);
    expect($progresoHoy['dias_restantes'])->toBe(0)
        ->and($progresoHoy['estado'])->toBe(EstadoMeta::EnCurso)
        ->and($progresoHoy['ritmo_sugerido']['diario'])->toBe(30000);
});

test('resumen global y listado de metas filtran por tenant, estado derivado y prioridad', function () {
    [$actor, $otro] = [LibroDiarioFixtures::usuarioRegular(), LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(CalcularProgresoMeta::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    $enCurso = MetaFinanciera::factory()->delOwner($actor)->baja()->create([
        'monto_objetivo' => 100000,
        'fecha_limite' => '2027-01-31',
    ]);
    AporteMeta::factory()->delOwner($actor)->create(['meta_id' => $enCurso->id, 'monto' => 50000]);

    $completada = MetaFinanciera::factory()->delOwner($actor)->alta()->create([
        'monto_objetivo' => 100000,
        'fecha_limite' => '2027-02-28',
    ]);
    AporteMeta::factory()->delOwner($actor)->create(['meta_id' => $completada->id, 'monto' => 100000]);

    $vencida = MetaFinanciera::factory()->delOwner($actor)->create([
        'monto_objetivo' => 100000,
        'fecha_limite' => '2026-12-20',
    ]);

    MetaFinanciera::factory()->delOwner($otro)->create(['monto_objetivo' => 999999]);

    $metas = MetaFinanciera::query()
        ->where('owner_id', $actor->getOwnerId())
        ->with('aportes')
        ->get();

    $resumen = $servicio->resumenGlobal($metas, $hoy);

    expect($resumen['total_metas'])->toBe(3)
        ->and($resumen['completadas'])->toBe(1)
        ->and($resumen['en_curso'])->toBe(1)
        ->and($resumen['vencidas'])->toBe(1)
        ->and($resumen['monto_objetivo_total'])->toBe(300000)
        ->and($resumen['monto_aportado_total'])->toBe(150000)
        ->and($resumen['monto_restante_total'])->toBe(150000)
        ->and($resumen['porcentaje_avance'])->toBe(50.0);

    $lista = $servicio->listar($actor->getOwnerId(), [], 10, 1, $hoy);
    expect($lista->total())->toBe(3)
        ->and($lista->items()[0]['meta']->id)->toBe($completada->id)
        ->and($lista->items()[1]['meta']->id)->toBe($vencida->id)
        ->and($lista->items()[2]['meta']->id)->toBe($enCurso->id);

    $soloVencidas = $servicio->listar($actor->getOwnerId(), ['estado' => 'vencida'], 10, 1, $hoy);
    expect($soloVencidas->total())->toBe(1)
        ->and($soloVencidas->items()[0]['meta']->id)->toBe($vencida->id);

    $soloAlta = $servicio->listar($actor->getOwnerId(), ['prioridad' => PrioridadMeta::Alta->value], 10, 1, $hoy);
    expect($soloAlta->total())->toBe(1)
        ->and($soloAlta->items()[0]['meta']->id)->toBe($completada->id);
});

test('reporte de flujo de caja agrupa por día, semana y mes solo con confirmados', function () {
    [$actor, $otro] = [LibroDiarioFixtures::usuarioRegular(), LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(ReporteLibroDiarioService::class);

    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 100000,
        'fecha' => '2026-12-01',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create([
        'monto' => 50000,
        'fecha' => '2026-12-01',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 20000,
        'fecha' => '2026-12-02',
    ]);
    MovimientoFinanciero::factory()->pago()->delOwner($actor)->create([
        'monto' => 5000,
        'fecha' => '2026-12-08',
    ]);
    MovimientoFinanciero::factory()->egreso()->delOwner($otro)->create([
        'monto' => 999999,
        'fecha' => '2026-12-01',
    ]);

    $diario = $servicio->flujoCaja(
        $actor->getOwnerId(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2026-12-03'),
        'dia',
    );

    expect($diario['items'])->toHaveCount(3)
        ->and($diario['maximo'])->toBe(100000)
        ->and($diario['items'][0])->toMatchArray([
            'clave' => '2026-12-01',
            'etiqueta' => '01/12',
            'ingresos' => 100000,
            'salidas' => 0,
            'neto' => 100000,
        ])
        ->and($diario['items'][1])->toMatchArray([
            'clave' => '2026-12-02',
            'gastos' => 20000,
            'salidas' => 20000,
            'neto' => -20000,
        ])
        ->and($diario['items'][2])->toMatchArray([
            'clave' => '2026-12-03',
            'ingresos' => 0,
            'salidas' => 0,
            'neto' => 0,
        ]);

    $semanal = $servicio->flujoCaja(
        $actor->getOwnerId(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2026-12-15'),
        'semana',
    );

    expect($semanal['items'])->toHaveCount(3)
        ->and($semanal['items'][0]['clave'])->toBe('2026-11-30')
        ->and($semanal['items'][0]['ingresos'])->toBe(100000)
        ->and($semanal['items'][0]['gastos'])->toBe(20000)
        ->and($semanal['items'][1]['clave'])->toBe('2026-12-07')
        ->and($semanal['items'][1]['pagos'])->toBe(5000)
        ->and($semanal['items'][2]['clave'])->toBe('2026-12-14');

    $mensual = $servicio->flujoCaja(
        $actor->getOwnerId(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2027-01-31'),
        'mes',
    );

    expect($mensual['items'])->toHaveCount(2)
        ->and($mensual['items'][0]['clave'])->toBe('2026-12')
        ->and($mensual['items'][0]['ingresos'])->toBe(100000)
        ->and($mensual['items'][0]['salidas'])->toBe(25000)
        ->and($mensual['items'][1]['clave'])->toBe('2027-01')
        ->and($mensual['items'][1]['salidas'])->toBe(0);
});

test('reporte completo incluye desglose de categorías, resumen y progreso de metas', function () {
    [$actor, $otro] = [LibroDiarioFixtures::usuarioRegular(), LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(ReporteLibroDiarioService::class);

    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 500000,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 100000,
        'fecha' => '2026-12-11',
        'categoria' => 'Insumos',
    ]);
    MovimientoFinanciero::factory()->pago()->delOwner($actor)->create([
        'monto' => 30000,
        'fecha' => '2026-12-12',
        'categoria' => 'Insumos',
    ]);
    MovimientoFinanciero::factory()->egreso()->delOwner($actor)->create([
        'monto' => 70000,
        'fecha' => '2026-12-13',
        'categoria' => 'Arriendo',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->pendiente()->create([
        'monto' => 999999,
        'fecha' => '2026-12-12',
        'categoria' => 'Insumos',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($otro)->create([
        'monto' => 500000,
        'fecha' => '2026-12-12',
        'categoria' => 'Insumos',
    ]);

    MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Equipo nuevo',
        'monto_objetivo' => 100000,
        'fecha_limite' => '2027-01-10',
    ]);

    $reporte = $servicio->reporteCompleto(
        $actor->getOwnerId(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2026-12-31'),
        'dia',
        CarbonImmutable::parse('2026-12-27'),
    );

    expect($reporte['resumen']['ingresos'])->toBe(500000)
        ->and($reporte['resumen']['salidas_totales'])->toBe(200000)
        ->and($reporte['categorias']['total'])->toBe(200000)
        ->and($reporte['categorias']['cantidad'])->toBe(3)
        ->and($reporte['categorias']['items'])->toHaveCount(2)
        ->and($reporte['categorias']['items'][0])->toMatchArray([
            'categoria' => 'Insumos',
            'monto' => 130000,
            'cantidad' => 2,
            'porcentaje' => 65.0,
        ])
        ->and($reporte['categorias']['items'][1])->toMatchArray([
            'categoria' => 'Arriendo',
            'monto' => 70000,
            'cantidad' => 1,
            'porcentaje' => 35.0,
        ])
        ->and($reporte['metas']['resumen']['total_metas'])->toBe(1)
        ->and($reporte['metas']['items'][0]['nombre'])->toBe('Equipo nuevo')
        ->and($reporte['flujo_caja']['items'])->toHaveCount(31);
});

test('consejos sin datos indican comenzar el libro diario y son deterministas', function () {
    [$actor] = [LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(GenerarConsejosAdministracion::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    $primero = $servicio->generar($actor->getOwnerId(), $hoy);
    $segundo = $servicio->generar($actor->getOwnerId(), $hoy);

    expect($primero)->toBe($segundo)
        ->and($primero['periodo'])->toBe(['desde' => '2026-11-28', 'hasta' => '2026-12-27'])
        ->and($primero['comparacion'])->toBe(['desde' => '2026-10-29', 'hasta' => '2026-11-27'])
        ->and($primero['consejos'])->toHaveCount(1)
        ->and($primero['consejos'][0]['clave'])->toBe('sin_datos')
        ->and($primero['consejos'][0]['prioridad'])->toBe('alta');
});

test('consejos detectan flujo negativo, alza y concentración de categorías comparando 30 días', function () {
    [$actor, $otro] = [LibroDiarioFixtures::usuarioRegular(), LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(GenerarConsejosAdministracion::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    // Período actual: 2026-11-28 al 2026-12-27
    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 1000000,
        'fecha' => '2026-12-05',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 800000,
        'fecha' => '2026-12-10',
        'categoria' => 'Marketing',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 500000,
        'fecha' => '2026-12-15',
        'categoria' => 'Marketing',
    ]);

    // Período anterior: 2026-10-29 al 2026-11-27
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 500000,
        'fecha' => '2026-11-10',
        'categoria' => 'Marketing',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 9000000,
        'fecha' => '2026-11-11',
        'categoria' => 'Otro tenant',
    ])->update(['owner_id' => $otro->getOwnerId()]);

    $resultado = $servicio->generar($actor->getOwnerId(), $hoy);
    $claves = collect($resultado['consejos'])->pluck('clave')->all();

    expect($resultado['resumen']['ingresos'])->toBe(1000000)
        ->and($resultado['resumen']['salidas_totales'])->toBe(1300000)
        ->and($resultado['resumen']['saldo_neto'])->toBe(-300000)
        ->and($resultado['resumen_anterior']['salidas_totales'])->toBe(500000)
        ->and($claves)->toContain('flujo_negativo')
        ->and($claves)->toContain('categoria_concentrada')
        ->and($claves)->toContain('categoria_al_alza')
        ->and($claves)->toContain('sin_metas');

    $alerta = collect($resultado['consejos'])->firstWhere('clave', 'categoria_al_alza');
    expect($alerta['datos']['categoria'])->toBe('Marketing')
        ->and($alerta['datos']['monto_actual'])->toBe(1300000)
        ->and($alerta['datos']['monto_anterior'])->toBe(500000)
        ->and($alerta['datos']['variacion_porcentaje'])->toBe(160.0)
        ->and($resultado['consejos'][0]['prioridad'])->toBe('alta');
});

test('consejos reconocen tasa de ahorro saludable y estados de metas', function () {
    [$actor] = [LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(GenerarConsejosAdministracion::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 1000000,
        'fecha' => '2026-12-05',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 200000,
        'fecha' => '2026-12-06',
        'categoria' => 'Insumos',
    ]);

    $vencida = MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Meta vencida',
        'monto_objetivo' => 100000,
        'fecha_limite' => '2026-12-20',
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $vencida->id,
        'monto' => 10000,
        'fecha' => '2026-12-01',
    ]);

    $cerca = MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Meta cerca',
        'monto_objetivo' => 100000,
        'fecha_limite' => '2027-01-15',
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $cerca->id,
        'monto' => 90000,
        'fecha' => '2026-12-10',
    ]);

    $completada = MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Meta lograda',
        'monto_objetivo' => 50000,
        'fecha_limite' => '2027-01-15',
    ]);
    AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $completada->id,
        'monto' => 50000,
        'fecha' => '2026-12-11',
    ]);

    $estancada = MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Meta antigua',
        'monto_objetivo' => 80000,
        'fecha_limite' => '2027-02-15',
    ]);
    $estancada->forceFill(['created_at' => now()->subDays(20)])->save();

    $resultado = $servicio->generar($actor->getOwnerId(), $hoy);
    $claves = collect($resultado['consejos'])->pluck('clave')->all();

    expect($claves)->toContain('tasa_ahorro_saludable')
        ->and($claves)->toContain('meta_vencida_'.$vencida->id)
        ->and($claves)->toContain('meta_cerca_'.$cerca->id)
        ->and($claves)->toContain('meta_completada_'.$completada->id)
        ->and($claves)->toContain('meta_estancada_'.$estancada->id)
        ->and(collect($resultado['consejos'])->firstWhere('clave', 'tasa_ahorro_saludable')['datos']['tasa_ahorro_porcentaje'])->toBe(80.0);
});

test('consejos limitan a ocho recomendaciones ordenadas por prioridad y tipo', function () {
    [$actor] = [LibroDiarioFixtures::usuarioRegular()];
    $servicio = app(GenerarConsejosAdministracion::class);
    $hoy = CarbonImmutable::parse('2026-12-27');

    for ($i = 1; $i <= 10; $i++) {
        MetaFinanciera::factory()->delOwner($actor)->create([
            'nombre' => 'Vencida '.$i,
            'monto_objetivo' => 100000,
            'fecha_limite' => '2026-12-01',
        ]);
    }

    $resultado = $servicio->generar($actor->getOwnerId(), $hoy);

    expect($resultado['consejos'])->toHaveCount(8)
        ->and($resultado['consejos'][0]['tipo'])->toBe('alerta')
        ->and($resultado['consejos'][0]['prioridad'])->toBe('alta');

    $pesos = ['alta' => 3, 'media' => 2, 'baja' => 1];
    $anterior = null;

    foreach ($resultado['consejos'] as $consejo) {
        if ($anterior !== null) {
            expect($pesos[$consejo['prioridad']])->toBeLessThanOrEqual($pesos[$anterior['prioridad']]);
        }
        $anterior = $consejo;
    }
});
