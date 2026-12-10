<?php

use App\Models\User;
use App\Models\Venta;
use Inertia\Testing\AssertableInertia as Assert;

test('el widget de pendiente pago incluye las ventas pendientes del tenant', function () {
    $owner = User::factory()->create();
    $otroOwner = User::factory()->create();

    Venta::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'estado' => 'pendiente',
        'fecha' => now()->toDateString(),
        'total' => 75000,
    ]);

    Venta::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'estado' => 'pagada',
        'fecha' => now()->toDateString(),
        'total' => 120000,
    ]);

    // Las ventas de otro tenant no deben sumarse al widget.
    Venta::factory()->create([
        'owner_id' => $otroOwner->getOwnerId(),
        'estado' => 'pendiente',
        'fecha' => now()->toDateString(),
        'total' => 999000,
    ]);

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/Dashboard')
            ->where('metricsSummary', function (array $metrics): bool {
                $pendiente = collect($metrics)->firstWhere('id', 'pagos_pendientes_total');
                $ingresos = collect($metrics)->firstWhere('id', 'ingresos_dia');

                return $pendiente !== null
                    && (int) $pendiente['value'] === 75000
                    && $pendiente['sub_label'] === '1 venta pendiente'
                    && (int) $ingresos['value'] === 120000;
            }));
});
