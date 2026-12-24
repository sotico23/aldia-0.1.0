<?php

use App\Imports\CuotasPendientesImport;
use App\Imports\PrestamosImport;
use App\Models\Empleado;
use App\Models\Prestamo;
use App\Models\PrestamoCuota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->empleado = Empleado::factory()->create([
        'owner_id' => $this->user->getOwnerId(),
        'creator_id' => $this->user->id,
        'user_id' => null,
        'rut' => '12345678-9',
    ]);
    $this->actingAs($this->user);
});

test('importa préstamos y genera el calendario de cuotas dentro de la cuenta', function () {
    (new PrestamosImport)->collection(collect([
        collect([
            'empleado_id' => $this->empleado->id,
            'tipo' => 'prestamo',
            'monto_total' => 300000,
            'numero_cuotas' => 3,
            'frecuencia' => 'mensual',
            'fecha_inicio' => '2026-01-15',
        ]),
    ]));

    $prestamo = Prestamo::query()->sole();

    expect($prestamo->owner_id)->toBe($this->user->getOwnerId())
        ->and($prestamo->cuotas)->toHaveCount(3)
        ->and((float) $prestamo->cuotas->last()->monto)->toBe(100000.0);
});

test('importa pagos de cuotas pendientes y actualiza el saldo del préstamo', function () {
    $prestamo = Prestamo::create([
        'owner_id' => $this->user->getOwnerId(),
        'empleado_id' => $this->empleado->id,
        'tipo' => 'prestamo',
        'monto_total' => 200000,
        'monto_cuota' => 100000,
        'numero_cuotas' => 2,
        'cuotas_pagadas' => 0,
        'saldo_pendiente' => 200000,
        'fecha_inicio' => '2026-01-01',
        'fecha_fin' => '2026-02-01',
        'frecuencia' => 'mensual',
        'estado' => 'activo',
    ]);
    $cuota = PrestamoCuota::create([
        'owner_id' => $this->user->getOwnerId(),
        'prestamo_id' => $prestamo->id,
        'numero_cuota' => 1,
        'monto' => 100000,
        'fecha_vencimiento' => '2026-01-01',
        'estado' => 'pendiente',
    ]);

    (new CuotasPendientesImport)->collection(collect([
        collect([
            'cuota_id' => $cuota->id,
            'fecha_pago' => '2026-01-20',
            'monto_pagado' => 100000,
            'metodo_pago' => 'transferencia',
            'referencia_pago' => 'TRX-1',
        ]),
    ]));

    expect($cuota->fresh()->estado)->toBe('pagada')
        ->and((int) $prestamo->fresh()->cuotas_pagadas)->toBe(1)
        ->and((float) $prestamo->fresh()->saldo_pendiente)->toBe(100000.0);
});
