<?php

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function crearVentaPosTermica(User $user, bool $esPos = true): Venta
{
    $cliente = Cliente::factory()->create([
        'owner_id' => $user->getOwnerId(),
        'nombre' => 'Cliente POS',
        'direccion' => 'Direccion POS 123',
        'telefono' => '+56 9 11112222',
    ]);

    $venta = Venta::factory()->for($user, 'user')->for($cliente, 'cliente')->create([
        'owner_id' => $user->getOwnerId(),
        'numero' => uniqid('POS-TERMICO-'),
        'folio' => null,
        'es_pos' => $esPos,
        'estado' => 'pagada',
        'subtotal' => 3000,
        'iva' => 570,
        'total' => 3570,
        'monto_descuento' => 0,
        'metodo_pago' => 'efectivo',
    ]);

    $producto = Producto::factory()->create([
        'owner_id' => $user->getOwnerId(),
        'nombre' => 'Producto POS',
    ]);

    $venta->detalleVentas()->create([
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario' => 1500,
        'subtotal' => 3000,
    ]);

    return $venta;
}

test('genera la vista termica de 58 mm para una venta POS', function () {
    $owner = User::factory()->create([
        'name' => 'Usuario POS',
        'business_name' => 'Comercio POS',
        'rut' => '76.543.210-K',
    ]);
    $owner->syncRoles([]);
    $owner->givePermissionTo(Permission::findOrCreate('ventas.pos.viewAny'));
    $this->actingAs($owner);

    $venta = crearVentaPosTermica($owner);

    $this->get(route('pos.ticket-termico', $venta))
        ->assertOk()
        ->assertSee('Imprimir ticket')
        ->assertSee('size: 58mm auto', false)
        ->assertSee('viewport-fit=cover', false)
        ->assertSeeTextInOrder([
            'Comercio POS',
            'RUT: 76.543.210-K',
            'Cliente POS',
            'Direccion POS 123',
            'Producto POS',
            '$3.000',
            'Subtotal',
            'IVA',
            'TOTAL',
            '$3.570',
            'Pago: efectivo',
        ]);
});

test('expone el payload ESC/POS de 58 mm con la configuracion de la impresora para POS', function () {
    $owner = User::factory()->create([
        'name' => 'Usuario POS',
        'business_name' => 'Comercio POS',
    ]);
    $owner->syncRoles([]);
    $owner->givePermissionTo(Permission::findOrCreate('ventas.pos.viewAny'));
    $this->actingAs($owner);

    $venta = crearVentaPosTermica($owner);

    $response = $this->getJson(route('pos.ticket-escpos', $venta))
        ->assertOk()
        ->assertJsonPath('columns', 32)
        ->assertJsonPath('paper_width_mm', 58)
        ->assertJsonPath('printer_name', 'CY-BX58D-9B09')
        ->assertJsonPath('encoding', 'cp850')
        ->assertJsonPath('codepage', 2)
        ->assertJsonPath('kanji_mode_disabled', true)
        ->assertJsonPath('fallback_url', route('pos.ticket-termico', ['venta' => $venta, 'autoprint' => 1]));

    $bytes = base64_decode((string) $response->json('payload'), true);

    expect($bytes)->not->toBeFalse();
    expect($bytes)->toStartWith("\x1B\x40\x1C\x2E\x1B\x74\x02");
    expect($bytes)->toContain("\x1D\x56");

    $decoded = mb_convert_encoding($bytes, 'UTF-8', 'CP850');

    expect($decoded)->toContain('COMERCIO POS');
    expect($decoded)->toContain('Cliente: Cliente POS');
    expect($decoded)->toContain('Producto POS');
    expect($decoded)->toContain('$3.570');

    $plainText = (string) $response->json('plain_text');

    expect($plainText)->toContain('Producto POS')
        ->and($plainText)->toContain('$3.570');

    foreach (explode("\n", rtrim($plainText, "\n")) as $line) {
        expect(mb_strwidth($line))->toBeLessThanOrEqual(32);
    }

    $this->postJson(route('pos.ticket-escpos', $venta))
        ->assertOk()
        ->assertJsonPath('columns', 32)
        ->assertJsonPath('paper_width_mm', 58);

    $this->getJson(route('pos.ticket-escpos', ['venta' => $venta, 'encoding' => 'gbk']))
        ->assertUnprocessable();
});

test('protege la impresion termica POS por permisos, cajero y venta POS', function () {
    $cashier = User::factory()->create();
    $cashier->syncRoles([]);
    $cashier->givePermissionTo(Permission::findOrCreate('ventas.pos.viewAny'));

    $otherCashier = User::factory()->create(['creator_id' => $cashier->id]);
    $otherCashier->syncRoles([]);

    $ventaAjena = crearVentaPosTermica($otherCashier);

    $this->get(route('pos.ticket-termico', $ventaAjena))
        ->assertRedirect(route('login'));

    $this->actingAs($cashier)
        ->get(route('pos.ticket-termico', $ventaAjena))
        ->assertForbidden();

    $this->actingAs($cashier)
        ->getJson(route('pos.ticket-escpos', $ventaAjena))
        ->assertForbidden();

    $ventaNoPos = crearVentaPosTermica($cashier, false);

    $this->actingAs($cashier)
        ->get(route('pos.ticket-termico', $ventaNoPos))
        ->assertNotFound();

    $this->actingAs($cashier)
        ->getJson(route('pos.ticket-escpos', $ventaNoPos))
        ->assertNotFound();

    $sinPermiso = User::factory()->create();
    $sinPermiso->syncRoles([]);
    $this->actingAs($sinPermiso);
    $ventaSinPermiso = crearVentaPosTermica($sinPermiso);

    $this->actingAs($sinPermiso)
        ->get(route('pos.ticket-termico', $ventaSinPermiso))
        ->assertForbidden();

    $this->actingAs($sinPermiso)
        ->getJson(route('pos.ticket-escpos', $ventaSinPermiso))
        ->assertForbidden();
});
