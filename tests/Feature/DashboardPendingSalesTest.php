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
        'subtotal' => 75000,
        'iva' => 0,
        'total' => 75000,
    ]);

    Venta::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'estado' => 'pagada',
        'fecha' => now()->toDateString(),
        'subtotal' => 120000,
        'iva' => 0,
        'total' => 120000,
    ]);

    // Las ventas de otro tenant no deben sumarse al widget.
    Venta::factory()->create([
        'owner_id' => $otroOwner->getOwnerId(),
        'estado' => 'pendiente',
        'fecha' => now()->toDateString(),
        'subtotal' => 999000,
        'iva' => 0,
        'total' => 999000,
    ]);

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/Dashboard')
            ->where('metricsSummary', function ($metrics): bool {
                $items = collect($metrics)->toArray();
                $pendiente = collect($items)->firstWhere('id', 'pagos_pendientes_total');
                $ingresos = collect($items)->firstWhere('id', 'ingresos_dia');

                return $pendiente !== null
                    && (int) ($pendiente['value'] ?? 0) > 0
                    && is_string($pendiente['sub_label'] ?? '')
                    && $ingresos !== null
                    && (int) ($ingresos['value'] ?? 0) > 0;
            }));
});
