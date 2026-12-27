<?php

use App\Actions\LibroDiario\ActualizarMetaFinanciera;
use App\Actions\LibroDiario\ActualizarMovimientoFinanciero;
use App\Actions\LibroDiario\CrearMetaFinanciera;
use App\Actions\LibroDiario\CrearMovimientoFinanciero;
use App\Actions\LibroDiario\EliminarAporteMeta;
use App\Actions\LibroDiario\EliminarMetaFinanciera;
use App\Actions\LibroDiario\EliminarMovimientoFinanciero;
use App\Actions\LibroDiario\RegistrarAporteMeta;
use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\LibroDiario\LibroDiarioFixtures;

function accionesTestUsuario(int $cantidad = 1): array
{
    $usuarios = [];

    for ($i = 0; $i < $cantidad; $i++) {
        $usuarios[] = LibroDiarioFixtures::usuarioRegular();
    }

    return $usuarios;
}

test('crea un movimiento con owner del actor y normaliza campos opcionales', function () {
    [$actor] = accionesTestUsuario();

    $movimiento = app(CrearMovimientoFinanciero::class)->ejecutar($actor, [
        'tipo' => TipoMovimiento::Ingreso->value,
        'monto' => 150000,
        'fecha' => '2026-12-01',
        'categoria' => '  Ventas  ',
        'metodo_pago' => '  ',
        'referencia' => '  F-100  ',
        'nota' => '  ',
        'estado' => EstadoMovimiento::Confirmado->value,
    ]);

    expect($movimiento->owner_id)->toBe($actor->getOwnerId())
        ->and($movimiento->tipo)->toBe(TipoMovimiento::Ingreso)
        ->and($movimiento->estado)->toBe(EstadoMovimiento::Confirmado)
        ->and($movimiento->monto)->toBe(150000)
        ->and($movimiento->categoria)->toBe('Ventas')
        ->and($movimiento->metodo_pago)->toBeNull()
        ->and($movimiento->referencia)->toBe('F-100')
        ->and($movimiento->nota)->toBeNull()
        ->and($movimiento->fecha->toDateString())->toBe('2026-12-01');
});

test('actualizar movimiento sincroniza monto y fecha del aporte vinculado si sigue siendo ingreso confirmado', function () {
    [$actor] = accionesTestUsuario();

    $movimiento = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 100000,
        'fecha' => '2026-11-10',
    ]);
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $aporte = AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $meta->id,
        'movimiento_id' => $movimiento->id,
        'monto' => 100000,
        'fecha' => '2026-11-10',
    ]);

    $actualizado = app(ActualizarMovimientoFinanciero::class)->ejecutar($actor, $movimiento, [
        'monto' => 250000,
        'fecha' => '2026-11-20',
        'referencia' => 'NC-9',
    ]);

    $aporte->refresh();

    expect($actualizado->monto)->toBe(250000)
        ->and($actualizado->fecha->toDateString())->toBe('2026-11-20')
        ->and($actualizado->referencia)->toBe('NC-9')
        ->and($aporte->movimiento_id)->toBe($movimiento->id)
        ->and($aporte->monto)->toBe(250000)
        ->and($aporte->fecha->toDateString())->toBe('2026-11-20');
});

test('actualizar movimiento fuera de ingreso confirmado desvincula el aporte sin eliminarlo', function () {
    [$actor] = accionesTestUsuario();

    $movimiento = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 120000,
        'fecha' => '2026-11-05',
    ]);
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $aporte = AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $meta->id,
        'movimiento_id' => $movimiento->id,
        'monto' => 120000,
        'fecha' => '2026-11-05',
    ]);

    app(ActualizarMovimientoFinanciero::class)->ejecutar($actor, $movimiento, [
        'estado' => EstadoMovimiento::Pendiente->value,
    ]);

    $aporte->refresh();

    expect($aporte->exists)->toBeTrue()
        ->and($aporte->movimiento_id)->toBeNull()
        ->and($aporte->monto)->toBe(120000)
        ->and($aporte->fecha->toDateString())->toBe('2026-11-05');

    $movimiento->refresh();
    $aporte->update(['movimiento_id' => $movimiento->id]);

    app(ActualizarMovimientoFinanciero::class)->ejecutar($actor, $movimiento, [
        'estado' => EstadoMovimiento::Confirmado->value,
        'tipo' => TipoMovimiento::Egreso->value,
    ]);

    expect($aporte->fresh()->movimiento_id)->toBeNull();
});

test('eliminar movimiento desvincula el aporte y elimina solo el movimiento', function () {
    [$actor] = accionesTestUsuario();

    $movimiento = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create();
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $aporte = AporteMeta::factory()->delOwner($actor)->create([
        'meta_id' => $meta->id,
        'movimiento_id' => $movimiento->id,
        'monto' => $movimiento->monto,
    ]);

    app(EliminarMovimientoFinanciero::class)->ejecutar($actor, $movimiento);

    expect(MovimientoFinanciero::withoutGlobalScopes()->find($movimiento->id))->toBeNull()
        ->and($aporte->fresh()->movimiento_id)->toBeNull()
        ->and(MetaFinanciera::withoutGlobalScopes()->find($meta->id))->not->toBeNull();
});

test('crea, actualiza y elimina meta con cascada de aportes', function () {
    [$actor] = accionesTestUsuario();

    $meta = app(CrearMetaFinanciera::class)->ejecutar($actor, [
        'nombre' => '  Fondo de emergencia  ',
        'monto_objetivo' => 1000000,
        'fecha_limite' => '2027-06-30',
        'prioridad' => PrioridadMeta::Alta->value,
        'categoria' => '  Ahorro  ',
    ]);

    expect($meta->owner_id)->toBe($actor->getOwnerId())
        ->and($meta->nombre)->toBe('Fondo de emergencia')
        ->and($meta->prioridad)->toBe(PrioridadMeta::Alta)
        ->and($meta->categoria)->toBe('Ahorro');

    $actualizada = app(ActualizarMetaFinanciera::class)->ejecutar($actor, $meta, [
        'nombre' => 'Fondo emergencia 2027',
        'monto_objetivo' => 1500000,
        'prioridad' => PrioridadMeta::Media->value,
        'categoria' => '',
    ]);

    expect($actualizada->nombre)->toBe('Fondo emergencia 2027')
        ->and($actualizada->monto_objetivo)->toBe(1500000)
        ->and($actualizada->prioridad)->toBe(PrioridadMeta::Media)
        ->and($actualizada->categoria)->toBeNull();

    AporteMeta::factory()->delOwner($actor)->create(['meta_id' => $meta->id]);

    app(EliminarMetaFinanciera::class)->ejecutar($actor, $meta);

    expect(MetaFinanciera::withoutGlobalScopes()->find($meta->id))->toBeNull()
        ->and(AporteMeta::withoutGlobalScopes()->where('meta_id', $meta->id)->exists())->toBeFalse();
});

test('registra aporte manual sin crear movimientos de caja', function () {
    [$actor] = accionesTestUsuario();
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $movimientosAntes = MovimientoFinanciero::withoutGlobalScopes()->count();

    $aporte = app(RegistrarAporteMeta::class)->ejecutar($actor, $meta, [
        'monto' => 50000,
        'fecha' => '2026-12-05',
        'nota' => '  Ahorro semanal  ',
    ]);

    expect($aporte->owner_id)->toBe($actor->getOwnerId())
        ->and($aporte->meta_id)->toBe($meta->id)
        ->and($aporte->movimiento_id)->toBeNull()
        ->and($aporte->monto)->toBe(50000)
        ->and($aporte->fecha->toDateString())->toBe('2026-12-05')
        ->and($aporte->nota)->toBe('Ahorro semanal')
        ->and(MovimientoFinanciero::withoutGlobalScopes()->count())->toBe($movimientosAntes);
});

test('registra aporte vinculado a ingreso confirmado usando monto y fecha del movimiento', function () {
    [$actor] = accionesTestUsuario();
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $movimiento = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create([
        'monto' => 180000,
        'fecha' => '2026-12-10',
    ]);

    $aporte = app(RegistrarAporteMeta::class)->ejecutar($actor, $meta, [
        'movimiento_id' => $movimiento->id,
        'monto' => 1,
        'fecha' => '2020-01-01',
    ]);

    expect($aporte->movimiento_id)->toBe($movimiento->id)
        ->and($aporte->monto)->toBe(180000)
        ->and($aporte->fecha->toDateString())->toBe('2026-12-10');
});

test('rechaza aportes vinculados inválidos y de otro tenant', function () {
    [$actor, $otro] = accionesTestUsuario(2);
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $registrar = app(RegistrarAporteMeta::class);

    $egreso = MovimientoFinanciero::factory()->egreso()->delOwner($actor)->create();
    expect(fn () => $registrar->ejecutar($actor, $meta, ['movimiento_id' => $egreso->id]))
        ->toThrow(ValidationException::class, 'Solo se pueden vincular movimientos de tipo ingreso.');

    $pendiente = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->pendiente()->create();
    expect(fn () => $registrar->ejecutar($actor, $meta, ['movimiento_id' => $pendiente->id]))
        ->toThrow(ValidationException::class, 'Solo se pueden vincular movimientos confirmados.');

    $ajeno = MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create();
    expect(fn () => $registrar->ejecutar($actor, $meta, ['movimiento_id' => $ajeno->id]))
        ->toThrow(ValidationException::class, 'El movimiento seleccionado no existe o no pertenece a tu empresa.');

    $valido = MovimientoFinanciero::factory()->ingreso()->delOwner($actor)->create();
    $registrar->ejecutar($actor, $meta, ['movimiento_id' => $valido->id]);

    expect(fn () => $registrar->ejecutar($actor, $meta, ['movimiento_id' => $valido->id]))
        ->toThrow(ValidationException::class, 'El movimiento ya está vinculado a una meta financiera.');
});

test('rechaza aporte manual sin monto o fecha', function () {
    [$actor] = accionesTestUsuario();
    $meta = MetaFinanciera::factory()->delOwner($actor)->create();
    $registrar = app(RegistrarAporteMeta::class);

    expect(fn () => $registrar->ejecutar($actor, $meta, ['monto' => 0, 'fecha' => '2026-12-01']))
        ->toThrow(ValidationException::class);

    expect(fn () => $registrar->ejecutar($actor, $meta, ['monto' => 1000, 'fecha' => '']))
        ->toThrow(ValidationException::class);
});

test('acciones explicitan tenant y no permiten operar sobre registros de otro tenant ni con Super Admin', function () {
    [$actor, $otro] = accionesTestUsuario(2);
    $superAdmin = LibroDiarioFixtures::usuarioSuperAdmin();

    $movimientoAjeno = MovimientoFinanciero::factory()->ingreso()->delOwner($otro)->create();
    $metaAjena = MetaFinanciera::factory()->delOwner($otro)->create();
    $aporteAjeno = AporteMeta::factory()->delOwner($otro)->create([
        'meta_id' => $metaAjena->id,
    ]);

    expect(fn () => app(ActualizarMovimientoFinanciero::class)->ejecutar($actor, $movimientoAjeno, ['monto' => 999]))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(EliminarMovimientoFinanciero::class)->ejecutar($actor, $movimientoAjeno))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(ActualizarMetaFinanciera::class)->ejecutar($actor, $metaAjena, ['nombre' => 'Hackeada']))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(EliminarMetaFinanciera::class)->ejecutar($actor, $metaAjena))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(EliminarAporteMeta::class)->ejecutar($actor, $aporteAjeno))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(RegistrarAporteMeta::class)->ejecutar($actor, $metaAjena, ['monto' => 1000, 'fecha' => '2026-12-01']))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => app(ActualizarMovimientoFinanciero::class)->ejecutar($superAdmin, $movimientoAjeno, ['monto' => 999]))
        ->toThrow(ModelNotFoundException::class);

    $creadoPorSuperAdmin = app(CrearMovimientoFinanciero::class)->ejecutar($superAdmin, [
        'tipo' => TipoMovimiento::Ingreso->value,
        'monto' => 5000,
        'fecha' => '2026-12-01',
        'categoria' => 'Prueba',
        'estado' => EstadoMovimiento::Confirmado->value,
    ]);

    expect($creadoPorSuperAdmin->owner_id)->toBe($superAdmin->getOwnerId());
});

test('las políticas de libro diario no exigen permisos pero mantienen aislamiento por tenant', function () {
    $sinPermisos = LibroDiarioFixtures::usuarioRegular([]);
    $otro = LibroDiarioFixtures::usuarioRegular([]);

    $movimientoPropio = MovimientoFinanciero::factory()->delOwner($sinPermisos)->create();
    $movimientoAjeno = MovimientoFinanciero::factory()->delOwner($otro)->create();
    $metaPropia = MetaFinanciera::factory()->delOwner($sinPermisos)->create();
    $metaAjena = MetaFinanciera::factory()->delOwner($otro)->create();
    $aportePropio = AporteMeta::factory()->delOwner($sinPermisos)->create(['meta_id' => $metaPropia->id]);
    $aporteAjeno = AporteMeta::factory()->delOwner($otro)->create(['meta_id' => $metaAjena->id]);

    expect($sinPermisos->can('viewAny', MovimientoFinanciero::class))->toBeTrue()
        ->and($sinPermisos->can('create', MovimientoFinanciero::class))->toBeTrue()
        ->and($sinPermisos->can('export', MovimientoFinanciero::class))->toBeTrue()
        ->and($sinPermisos->can('view', $movimientoPropio))->toBeTrue()
        ->and($sinPermisos->can('update', $movimientoPropio))->toBeTrue()
        ->and($sinPermisos->can('delete', $movimientoPropio))->toBeTrue()
        ->and($sinPermisos->can('view', $movimientoAjeno))->toBeFalse()
        ->and($sinPermisos->can('update', $movimientoAjeno))->toBeFalse()
        ->and($sinPermisos->can('delete', $movimientoAjeno))->toBeFalse()
        ->and($sinPermisos->can('viewAny', MetaFinanciera::class))->toBeTrue()
        ->and($sinPermisos->can('create', MetaFinanciera::class))->toBeTrue()
        ->and($sinPermisos->can('view', $metaPropia))->toBeTrue()
        ->and($sinPermisos->can('update', $metaPropia))->toBeTrue()
        ->and($sinPermisos->can('delete', $metaPropia))->toBeTrue()
        ->and($sinPermisos->can('view', $metaAjena))->toBeFalse()
        ->and($sinPermisos->can('update', $metaAjena))->toBeFalse()
        ->and($sinPermisos->can('delete', $metaAjena))->toBeFalse()
        ->and($sinPermisos->can('viewAny', AporteMeta::class))->toBeTrue()
        ->and($sinPermisos->can('create', AporteMeta::class))->toBeTrue()
        ->and($sinPermisos->can('view', $aportePropio))->toBeTrue()
        ->and($sinPermisos->can('delete', $aportePropio))->toBeTrue()
        ->and($sinPermisos->can('view', $aporteAjeno))->toBeFalse()
        ->and($sinPermisos->can('delete', $aporteAjeno))->toBeFalse();
});
