<?php

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('muestra un ticket térmico imprimible con los productos de la venta', function () {
    $owner = User::factory()->create(['name' => 'Comercio Prueba']);
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $ownerId = $owner->getOwnerId();

    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $ownerId,
        'numero' => 'TICKET-80MM',
        'estado' => 'pagada',
        'metodo_pago' => 'efectivo',
    ]);
    $producto = Producto::factory()->create([
        'owner_id' => $ownerId,
        'nombre' => 'Producto Ticket',
    ]);
    $venta->detalleVentas()->create([
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario' => 1500,
        'subtotal' => 3000,
    ]);

    $this->get(route('ventas.ticket', $venta))
        ->assertOk()
        ->assertSee('Imprimir ticket')
        ->assertSeeTextInOrder([
            'Comercio Prueba',
            'N° TICKET-80MM',
            'Cliente: ',
            'Cant',
            'Producto',
            'Total',
            'Producto Ticket',
            '$3.000',
            'Subtotal',
            'TOTAL',
            'Pago: efectivo',
            'Gracias por su compra',
        ]);
});

test('imprime cada dato de contacto del cliente solo cuando está disponible', function (?string $direccion, ?string $telefono) {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $cliente = Cliente::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'direccion' => $direccion,
        'telefono' => $telefono,
    ]);
    $venta = Venta::factory()->for($owner, 'user')->for($cliente, 'cliente')->create([
        'owner_id' => $owner->getOwnerId(),
    ]);

    $response = $this->actingAs($owner)->get(route('ventas.ticket', $venta))->assertOk();

    if ($direccion !== null) {
        $response->assertSeeText('Dirección: '.$direccion);
    } else {
        $response->assertDontSeeText('Dirección:');
    }

    if ($telefono !== null) {
        $response->assertSeeText('Teléfono: '.$telefono);
    } else {
        $response->assertDontSeeText('Teléfono:');
    }
})->with([
    'ambos datos' => ['Av. Providencia 123', '+56 9 12345678'],
    'solo dirección' => ['Av. Providencia 123', null],
    'solo teléfono' => [null, '+56 9 12345678'],
    'sin datos' => [null, null],
]);

test('muestra la fecha de la venta con la hora real de registro y no 00:00', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));

    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
        'fecha' => '2026-12-09',
        'created_at' => '2026-12-09 21:35:00',
    ]);

    $this->actingAs($owner)
        ->get(route('ventas.ticket', $venta))
        ->assertOk()
        ->assertSeeText('09-12-2026 21:35')
        ->assertDontSeeText('09-12-2026 00:00');
});
