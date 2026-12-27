<?php

use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use Carbon\CarbonImmutable;
use Tests\Feature\LibroDiario\LibroDiarioFixtures;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

test('la api de libro diario rechaza peticiones sin token o con token inválido', function () {
    $this->getJson('/api/v1/libro-diario/movimientos')
        ->assertStatus(401)
        ->assertJsonPath('status', 'error');

    $this->withHeaders([
        'Accept' => 'application/json',
        'Authorization' => 'Bearer token-invalido',
    ])->getJson('/api/v1/libro-diario/movimientos')
        ->assertStatus(401)
        ->assertJsonPath('status', 'error');
});

test('la api de libro diario exige permisos por recurso y bloquea escrituras con trial expirado', function () {
    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $headers = LibroDiarioFixtures::headersApi($sinPermisos);

    foreach ([
        '/api/v1/libro-diario/movimientos',
        '/api/v1/libro-diario/metas',
        '/api/v1/libro-diario/graficos',
        '/api/v1/libro-diario/consejos',
    ] as $ruta) {
        $this->withHeaders($headers)->getJson($ruta)
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    $this->withHeaders($headers)->postJson('/api/v1/libro-diario/movimientos', [])
        ->assertForbidden();

    $soloLectura = LibroDiarioFixtures::usuarioRegular(['libro-diario.movimientos.viewAny']);
    $lecturaHeaders = LibroDiarioFixtures::headersApi($soloLectura);

    $this->withHeaders($lecturaHeaders)->getJson('/api/v1/libro-diario/movimientos')
        ->assertOk()
        ->assertJsonPath('status', 'ok');

    $this->withHeaders($lecturaHeaders)->postJson('/api/v1/libro-diario/movimientos', [])
        ->assertForbidden();

    $expirado = LibroDiarioFixtures::usuarioRegular(trialExpirado: true);
    $expiradoHeaders = LibroDiarioFixtures::headersApi($expirado);

    $this->withHeaders($expiradoHeaders)->getJson('/api/v1/libro-diario/movimientos')
        ->assertOk();

    $this->withHeaders($expiradoHeaders)->postJson('/api/v1/libro-diario/movimientos', [
        'tipo' => 'ingreso',
        'monto' => 10000,
        'fecha' => '2026-12-27',
        'categoria' => 'Ventas',
        'estado' => 'confirmado',
    ])
        ->assertForbidden()
        ->assertJsonPath('trial_expired', true);

    expect(MovimientoFinanciero::withoutGlobalScopes()
        ->where('owner_id', $expirado->getOwnerId())
        ->count())->toBe(0);

    $superAdmin = LibroDiarioFixtures::usuarioSuperAdmin();
    $adminHeaders = LibroDiarioFixtures::headersApi($superAdmin);

    $this->withHeaders($adminHeaders)->getJson('/api/v1/libro-diario/movimientos')
        ->assertOk();

    $this->withHeaders($adminHeaders)->postJson('/api/v1/libro-diario/movimientos', [
        'tipo' => 'ingreso',
        'monto' => 10000,
        'fecha' => '2026-12-27',
        'categoria' => 'Ventas',
        'estado' => 'confirmado',
    ])
        ->assertCreated()
        ->assertJsonPath('data.monto', 10000);
});

test('la api de movimientos permite CRUD, filtros, resumen y aislamiento por tenant', function () {
    $actor = LibroDiarioFixtures::usuarioRegular();
    $otro = LibroDiarioFixtures::usuarioRegular();
    $headers = LibroDiarioFixtures::headersApi($actor);
    $base = '/api/v1/libro-diario/movimientos';

    $this->withHeaders($headers)->postJson($base, [
        'tipo' => 'transferencia',
        'monto' => 100.5,
        'fecha' => '15/12/2026',
        'categoria' => '',
        'estado' => 'desconocido',
    ])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors(['tipo', 'monto', 'fecha', 'categoria', 'estado']);

    $creado = $this->withHeaders($headers)->postJson($base, [
        'tipo' => 'ingreso',
        'monto' => 250000,
        'fecha' => '2026-12-15',
        'categoria' => 'Ventas',
        'metodo_pago' => 'Transferencia',
        'referencia' => 'F-100',
        'nota' => 'Venta API',
        'estado' => 'confirmado',
    ]);

    $creado->assertCreated()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('message', 'Movimiento financiero creado correctamente.')
        ->assertJsonPath('data.tipo', 'ingreso')
        ->assertJsonPath('data.tipo_label', 'Ingreso')
        ->assertJsonPath('data.monto', 250000)
        ->assertJsonPath('data.fecha', '2026-12-15')
        ->assertJsonPath('data.categoria', 'Ventas')
        ->assertJsonPath('data.metodo_pago', 'Transferencia')
        ->assertJsonPath('data.referencia', 'F-100')
        ->assertJsonPath('data.nota', 'Venta API')
        ->assertJsonPath('data.estado', 'confirmado')
        ->assertJsonPath('data.estado_label', 'Confirmado')
        ->assertJsonPath('data.aporte_id', null)
        ->assertJsonStructure([
            'status',
            'message',
            'data' => [
                'id',
                'tipo',
                'tipo_label',
                'monto',
                'fecha',
                'categoria',
                'metodo_pago',
                'referencia',
                'nota',
                'estado',
                'estado_label',
                'aporte_id',
                'created_at',
                'updated_at',
            ],
        ]);

    expect($creado->json('data.created_at'))
        ->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/');

    $movimientoId = (int) $creado->json('data.id');

    $gasto = MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 50000,
        'fecha' => '2026-12-16',
        'categoria' => 'Insumos',
        'referencia' => 'GASTO-1',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create([
        'monto' => 999999,
        'fecha' => '2026-12-16',
        'categoria' => 'Pendiente',
    ]);
    $ajeno = MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create([
        'monto' => 888888,
        'fecha' => '2026-12-16',
    ]);

    $listado = $this->withHeaders($headers)->getJson($base.'?per_page=10');

    $listado->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('resumen.ingresos', 250000)
        ->assertJsonPath('resumen.egresos', 0)
        ->assertJsonPath('resumen.gastos', 50000)
        ->assertJsonPath('resumen.pagos', 0)
        ->assertJsonPath('resumen.salidas_totales', 50000)
        ->assertJsonPath('resumen.saldo_neto', 200000)
        ->assertJsonPath('resumen.cantidad', 2);

    expect(collect($listado->json('data'))->pluck('id'))->not->toContain($ajeno->id);

    $this->withHeaders($headers)->getJson($base.'?tipo=gasto')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $gasto->id)
        ->assertJsonPath('resumen.ingresos', 0)
        ->assertJsonPath('resumen.gastos', 50000);

    $this->withHeaders($headers)->getJson($base.'?search=GASTO-1&estado=confirmado')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.referencia', 'GASTO-1');

    $this->withHeaders($headers)->getJson($base.'?estado=pendiente')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.estado', 'pendiente')
        ->assertJsonPath('resumen.ingresos', 250000)
        ->assertJsonPath('resumen.gastos', 50000);

    $this->withHeaders($headers)->getJson($base.'?desde=2026-12-20&hasta=2026-12-10')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['hasta']);

    $this->withHeaders($headers)->getJson($base.'/'.$movimientoId)
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('data.id', $movimientoId)
        ->assertJsonPath('data.aporte_id', null);

    $this->withHeaders($headers)->getJson($base.'/'.$ajeno->id)
        ->assertNotFound();

    $superAdmin = LibroDiarioFixtures::usuarioSuperAdmin();
    $adminHeaders = LibroDiarioFixtures::headersApi($superAdmin);

    $this->withHeaders($adminHeaders)->getJson($base.'/'.$ajeno->id)
        ->assertNotFound();

    $this->withHeaders($headers)->patchJson($base.'/'.$movimientoId, [
        'monto' => 320000,
        'estado' => 'pendiente',
        'nota' => 'Actualizado',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Movimiento financiero actualizado correctamente.')
        ->assertJsonPath('data.monto', 320000)
        ->assertJsonPath('data.estado', 'pendiente')
        ->assertJsonPath('data.nota', 'Actualizado');

    $this->withHeaders($adminHeaders)->patchJson($base.'/'.$ajeno->id, [
        'monto' => 1,
    ])->assertNotFound();

    $this->withHeaders($headers)->deleteJson($base.'/'.$ajeno->id)->assertNotFound();
    $this->withHeaders($headers)->deleteJson($base.'/'.$movimientoId)->assertNoContent();

    expect(MovimientoFinanciero::withoutGlobalScopes()->find($movimientoId))->toBeNull()
        ->and(MovimientoFinanciero::withoutGlobalScopes()->find($ajeno->id))->not->toBeNull();
});

test('la api de metas y aportes calcula progreso, vincula ingresos y aísla tenants', function () {
    CarbonImmutable::setTestNow('2026-12-27 12:00:00');

    $actor = LibroDiarioFixtures::usuarioRegular();
    $otro = LibroDiarioFixtures::usuarioRegular();
    $headers = LibroDiarioFixtures::headersApi($actor);
    $baseMetas = '/api/v1/libro-diario/metas';

    $this->withHeaders($headers)->postJson($baseMetas, [
        'nombre' => '',
        'monto_objetivo' => 0,
        'fecha_limite' => '26/01/2027',
        'prioridad' => 'urgente',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nombre', 'monto_objetivo', 'fecha_limite', 'prioridad']);

    $creada = $this->withHeaders($headers)->postJson($baseMetas, [
        'nombre' => 'Fondo API',
        'monto_objetivo' => 1000000,
        'fecha_limite' => '2027-01-26',
        'prioridad' => 'alta',
        'categoria' => 'Ahorro',
    ]);

    $creada->assertCreated()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('message', 'Meta financiera creada correctamente.')
        ->assertJsonPath('data.nombre', 'Fondo API')
        ->assertJsonPath('data.monto_objetivo', 1000000)
        ->assertJsonPath('data.fecha_limite', '2027-01-26')
        ->assertJsonPath('data.prioridad', 'alta')
        ->assertJsonPath('data.categoria', 'Ahorro')
        ->assertJsonPath('data.monto_aportado', 0)
        ->assertJsonPath('data.monto_restante', 1000000)
        ->assertJsonPath('data.dias_restantes', 30)
        ->assertJsonPath('data.estado', 'en_curso')
        ->assertJsonPath('data.estado_label', 'En curso')
        ->assertJsonPath('data.ritmo_sugerido.diario', 33334)
        ->assertJsonPath('data.ritmo_sugerido.semanal', 233334)
        ->assertJsonPath('data.ritmo_sugerido.mensual', 1000000)
        ->assertJsonPath('data.aportes', []);

    $metaId = (int) $creada->json('data.id');

    $aporteManual = $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'monto' => 250000,
        'fecha' => '2026-12-20',
        'nota' => 'Abono manual',
    ]);

    $aporteManual->assertCreated()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('message', 'Aporte registrado correctamente.')
        ->assertJsonPath('data.meta_id', $metaId)
        ->assertJsonPath('data.movimiento_id', null)
        ->assertJsonPath('data.monto', 250000)
        ->assertJsonPath('data.fecha', '2026-12-20')
        ->assertJsonPath('data.nota', 'Abono manual')
        ->assertJsonPath('data.movimiento', null);

    $listado = $this->withHeaders($headers)->getJson($baseMetas.'?per_page=10');

    $listado->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $metaId)
        ->assertJsonPath('data.0.monto_aportado', 250000)
        ->assertJsonPath('data.0.monto_restante', 750000)
        ->assertJsonPath('resumen.total_metas', 1)
        ->assertJsonPath('resumen.monto_aportado_total', 250000);

    expect((float) $listado->json('data.0.porcentaje_avance'))->toBe(25.0)
        ->and((float) $listado->json('data.0.porcentaje_real'))->toBe(25.0);

    $this->withHeaders($headers)->getJson($baseMetas.'/'.$metaId)
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('data.id', $metaId)
        ->assertJsonPath('data.aportes.0.id', (int) $aporteManual->json('data.id'))
        ->assertJsonPath('data.aportes.0.monto', 250000);

    $ingreso = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 200000,
        'fecha' => '2026-12-22',
        'categoria' => 'Ventas',
    ]);
    $egreso = MovimientoFinanciero::factory()->egreso()->delOwner($actor)->create([
        'monto' => 50000,
        'fecha' => '2026-12-22',
    ]);
    $ingresoPendiente = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create([
        'monto' => 100000,
        'fecha' => '2026-12-22',
    ]);
    $ingresoAjeno = MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create([
        'monto' => 300000,
        'fecha' => '2026-12-22',
    ]);

    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'movimiento_id' => $egreso->id,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['movimiento_id']);

    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'movimiento_id' => $ingresoPendiente->id,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['movimiento_id']);

    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'movimiento_id' => $ingresoAjeno->id,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['movimiento_id']);

    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'movimiento_id' => $ingreso->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.movimiento_id', $ingreso->id)
        ->assertJsonPath('data.monto', 200000)
        ->assertJsonPath('data.fecha', '2026-12-22')
        ->assertJsonPath('data.movimiento.id', $ingreso->id)
        ->assertJsonPath('data.movimiento.monto', 200000);

    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaId.'/aportes', [
        'movimiento_id' => $ingreso->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.movimiento_id.0', 'El movimiento ya está vinculado a una meta financiera.');

    $aportes = $this->withHeaders($headers)->getJson($baseMetas.'/'.$metaId.'/aportes?per_page=10');

    $aportes->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.movimiento_id', $ingreso->id)
        ->assertJsonPath('data.0.movimiento.id', $ingreso->id)
        ->assertJsonPath('data.1.movimiento_id', null)
        ->assertJsonPath('data.1.movimiento', null);

    $this->withHeaders($headers)->patchJson($baseMetas.'/'.$metaId, [
        'nombre' => 'Fondo API 2027',
        'monto_objetivo' => 2000000,
        'prioridad' => 'media',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Meta financiera actualizada correctamente.')
        ->assertJsonPath('data.nombre', 'Fondo API 2027')
        ->assertJsonPath('data.monto_objetivo', 2000000)
        ->assertJsonPath('data.prioridad', 'media')
        ->assertJsonPath('data.fecha_limite', '2027-01-26')
        ->assertJsonPath('data.monto_aportado', 450000)
        ->assertJsonPath('data.monto_restante', 1550000);

    $metaAjena = MetaFinanciera::factory()->delOwner($otro)->create();
    $aporteAjeno = AporteMeta::factory()->delOwner($otro)->create([
        'meta_id' => $metaAjena->id,
    ]);

    $this->withHeaders($headers)->getJson($baseMetas.'/'.$metaAjena->id)->assertNotFound();
    $this->withHeaders($headers)->getJson($baseMetas.'/'.$metaAjena->id.'/aportes')->assertNotFound();
    $this->withHeaders($headers)->postJson($baseMetas.'/'.$metaAjena->id.'/aportes', [
        'monto' => 1000,
        'fecha' => '2026-12-22',
    ])->assertNotFound();
    $this->withHeaders($headers)->deleteJson('/api/v1/libro-diario/aportes/'.$aporteAjeno->id)->assertNotFound();
    $this->withHeaders($headers)->deleteJson($baseMetas.'/'.$metaAjena->id)->assertNotFound();

    $this->withHeaders($headers)->deleteJson('/api/v1/libro-diario/aportes/'.$aporteManual->json('data.id'))
        ->assertNoContent();

    expect(AporteMeta::withoutGlobalScopes()->find($aporteManual->json('data.id')))->toBeNull()
        ->and(AporteMeta::withoutGlobalScopes()->find($aporteAjeno->id))->not->toBeNull();

    $this->withHeaders($headers)->deleteJson($baseMetas.'/'.$metaId)->assertNoContent();

    expect(MetaFinanciera::withoutGlobalScopes()->find($metaId))->toBeNull()
        ->and(AporteMeta::withoutGlobalScopes()->where('meta_id', $metaId)->count())->toBe(0)
        ->and(MovimientoFinanciero::withoutGlobalScopes()->find($ingreso->id))->not->toBeNull();
});

test('la api de gráficos y consejos respeta contrato, validaciones y aislamiento por tenant', function () {
    CarbonImmutable::setTestNow('2026-12-27 12:00:00');

    $actor = LibroDiarioFixtures::usuarioRegular();
    $otro = LibroDiarioFixtures::usuarioRegular();
    $headers = LibroDiarioFixtures::headersApi($actor);

    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 500000,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->gasto()->delOwner($actor)->create([
        'monto' => 120000,
        'fecha' => '2026-12-12',
        'categoria' => 'Insumos',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create([
        'monto' => 999999,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);
    MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create([
        'monto' => 9999999,
        'fecha' => '2026-12-10',
        'categoria' => 'Ventas',
    ]);

    $meta = MetaFinanciera::factory()->delOwner($actor)->create([
        'nombre' => 'Meta visible API',
        'monto_objetivo' => 100000,
        'fecha_limite' => '2026-12-20',
    ]);
    MetaFinanciera::factory()->delOwner($otro)->create([
        'nombre' => 'Meta ajena API',
    ]);

    $graficos = $this->withHeaders($headers)->getJson('/api/v1/libro-diario/graficos');

    $graficos->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('data.desde', '2026-11-28')
        ->assertJsonPath('data.hasta', '2026-12-27')
        ->assertJsonPath('data.agrupacion', 'dia')
        ->assertJsonPath('data.resumen.ingresos', 500000)
        ->assertJsonPath('data.resumen.salidas_totales', 120000)
        ->assertJsonPath('data.resumen.saldo_neto', 380000)
        ->assertJsonPath('data.categorias.total', 120000)
        ->assertJsonPath('data.categorias.items.0.categoria', 'Insumos')
        ->assertJsonPath('data.categorias.items.0.monto', 120000)
        ->assertJsonPath('data.metas.items.0.nombre', 'Meta visible API')
        ->assertJsonPath('data.metas.items.0.estado', 'vencida');

    expect($graficos->json('data.flujo_caja.items'))->not->toBeEmpty()
        ->and(collect($graficos->json('data.metas.items'))->pluck('nombre'))->toContain('Meta visible API')
        ->and(collect($graficos->json('data.metas.items'))->pluck('nombre'))->not->toContain('Meta ajena API');

    $this->withHeaders($headers)
        ->getJson('/api/v1/libro-diario/graficos?desde=2026-12-10&hasta=2026-12-12&agrupacion=mes')
        ->assertOk()
        ->assertJsonPath('data.agrupacion', 'mes')
        ->assertJsonPath('data.resumen.ingresos', 500000)
        ->assertJsonPath('data.resumen.gastos', 120000);

    expect($this->withHeaders($headers)
        ->getJson('/api/v1/libro-diario/graficos?desde=2026-12-10&hasta=2026-12-12&agrupacion=mes')
        ->json('data.flujo_caja.items'))->toHaveCount(1);

    $this->withHeaders($headers)
        ->getJson('/api/v1/libro-diario/graficos?desde=2020-01-01&hasta=2026-12-27')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['desde']);

    $this->withHeaders($headers)
        ->getJson('/api/v1/libro-diario/graficos?desde=2026-12-31&hasta=2026-12-01')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['hasta']);

    $this->withHeaders($headers)
        ->getJson('/api/v1/libro-diario/graficos?agrupacion=trimestre')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['agrupacion']);

    $consejos = $this->withHeaders($headers)->getJson('/api/v1/libro-diario/consejos');

    $consejos->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('data.periodo.desde', '2026-11-28')
        ->assertJsonPath('data.periodo.hasta', '2026-12-27')
        ->assertJsonPath('data.comparacion.desde', '2026-10-29')
        ->assertJsonPath('data.comparacion.hasta', '2026-11-27')
        ->assertJsonPath('data.resumen.ingresos', 500000)
        ->assertJsonPath('data.resumen.salidas_totales', 120000);

    $claves = collect($consejos->json('data.consejos'))->pluck('clave');

    expect($claves)->toContain('meta_vencida_'.$meta->id)
        ->and($claves)->toContain('tasa_ahorro_saludable')
        ->and($consejos->json('data.consejos'))->not->toBeEmpty();

    foreach ($consejos->json('data.consejos') as $consejo) {
        expect($consejo)->toHaveKeys([
            'clave',
            'tipo',
            'prioridad',
            'titulo',
            'mensaje',
            'accion_sugerida',
            'meta_id',
            'categoria',
            'datos',
        ]);
    }
});
