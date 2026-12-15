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
        ->assertSee('size: 58mm auto', false)
        ->assertSee('viewport-fit=cover', false)
        ->assertSee('env(safe-area-inset-bottom)', false)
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

test('expone el payload ESC/POS de 58 mm con empresa, folio, cliente e impuestos', function () {
    $owner = User::factory()->create([
        'name' => 'Usuario Emisor',
        'business_name' => 'Comercio Prueba',
        'rut' => '76.543.210-K',
        'direccion' => 'Av. Providencia 123',
        'telefono' => '+56 9 12345678',
    ]);
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $cliente = Cliente::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'nombre' => 'Cliente Ticket',
        'direccion' => 'Dirección Falsa 456',
        'telefono' => '+56 9 87654321',
    ]);

    $venta = Venta::factory()->for($owner, 'user')->for($cliente, 'cliente')->create([
        'owner_id' => $owner->getOwnerId(),
        'numero' => 'TICKET-58',
        'folio' => 'FOLIO-58',
        'subtotal' => 3000,
        'iva' => 570,
        'total' => 3570,
        'monto_descuento' => 0,
        'metodo_pago' => 'efectivo',
        'fecha' => '2026-12-09',
        'created_at' => '2026-12-09 21:35:00',
    ]);
    $producto = Producto::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'nombre' => 'Jamón',
    ]);
    $venta->detalleVentas()->create([
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario' => 1500,
        'subtotal' => 3000,
    ]);

    $response = $this->getJson(route('ventas.ticket-escpos', $venta))
        ->assertOk()
        ->assertJsonPath('columns', 32)
        ->assertJsonPath('paper_width_mm', 58)
        ->assertJsonPath('printer_name', 'CY-BX58D-9B09')
        ->assertJsonPath('encoding', 'cp850')
        ->assertJsonPath('codepage', 2)
        ->assertJsonPath('kanji_mode_disabled', true)
        ->assertJsonPath('fallback_url', route('ventas.ticket', ['venta' => $venta, 'autoprint' => 1]));

    $bytes = base64_decode((string) $response->json('payload'), true);

    expect($bytes)->not->toBeFalse();
    expect($bytes)->toStartWith("\x1B\x40\x1C\x2E\x1B\x74\x02");
    expect($bytes)->toContain("\x1D\x56");
    expect($bytes)->toContain(mb_convert_encoding('Dirección', 'CP850', 'UTF-8'));
    expect($bytes)->toContain(mb_convert_encoding('Jamón', 'CP850', 'UTF-8'));

    $decoded = mb_convert_encoding($bytes, 'UTF-8', 'CP850');

    expect($decoded)->toContain('COMERCIO PRUEBA');
    expect($decoded)->toContain('RUT: 76.543.210-K');
    expect($decoded)->toContain('N° FOLIO-58');
    expect($decoded)->toContain('Cliente: Cliente Ticket');
    expect($decoded)->toContain('Dirección Falsa 456');
    expect($decoded)->toContain('Jamón');
    expect($decoded)->toContain('Subtotal');
    expect($decoded)->toContain('IVA');
    expect($decoded)->toContain('TOTAL');
    expect($decoded)->toContain('$3.570');

    $plainText = (string) $response->json('plain_text');
    expect($plainText)->toContain('Cliente: Cliente Ticket')
        ->and($plainText)->toContain('Dirección Falsa 456')
        ->and($plainText)->toContain('Jamón')
        ->and($plainText)->toContain('$3.570');

    foreach (explode("\n", rtrim($plainText, "\n")) as $line) {
        expect(mb_strwidth($line))->toBeLessThanOrEqual(32);
    }
});

test('soporta CP1252, ASCII transliterado y rechaza codificaciones no soportadas', function () {
    $owner = User::factory()->create();
    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));
    $this->actingAs($owner);
    $cliente = Cliente::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'nombre' => 'Cliente Acentos',
        'direccion' => 'Dirección Falsa 456',
    ]);
    $venta = Venta::factory()->for($owner, 'user')->for($cliente, 'cliente')->create([
        'owner_id' => $owner->getOwnerId(),
        'subtotal' => 3000,
        'iva' => 570,
        'total' => 3570,
    ]);
    $producto = Producto::factory()->create([
        'owner_id' => $owner->getOwnerId(),
        'nombre' => 'Jamón',
    ]);
    $venta->detalleVentas()->create([
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'precio_unitario' => 3000,
        'subtotal' => 3000,
    ]);

    $cp1252Response = $this->getJson(route('ventas.ticket-escpos', ['venta' => $venta, 'encoding' => 'cp1252']))
        ->assertOk()
        ->assertJsonPath('encoding', 'cp1252')
        ->assertJsonPath('codepage', 16);
    $cp1252Bytes = base64_decode((string) $cp1252Response->json('payload'), true);

    expect($cp1252Bytes)->not->toBeFalse();
    expect($cp1252Bytes)->toStartWith("\x1B\x40\x1C\x2E\x1B\x74\x10");
    expect($cp1252Bytes)->toContain(mb_convert_encoding('Dirección', 'Windows-1252', 'UTF-8'));
    expect($cp1252Bytes)->toContain(mb_convert_encoding('Jamón', 'Windows-1252', 'UTF-8'));
    expect(mb_convert_encoding($cp1252Bytes, 'UTF-8', 'Windows-1252'))
        ->toContain('Dirección Falsa 456')
        ->toContain('Jamón');

    $asciiResponse = $this->getJson(route('ventas.ticket-escpos', ['venta' => $venta, 'encoding' => 'ascii']))
        ->assertOk()
        ->assertJsonPath('encoding', 'ascii')
        ->assertJsonPath('codepage', 2);
    $asciiBytes = base64_decode((string) $asciiResponse->json('payload'), true);

    expect($asciiBytes)->not->toBeFalse();
    expect($asciiBytes)->toStartWith("\x1B\x40\x1C\x2E\x1B\x74\x02");
    expect(mb_convert_encoding($asciiBytes, 'UTF-8', 'ASCII'))
        ->toContain('Direccion Falsa 456')
        ->toContain('Jamon');
    expect(max(array_map('ord', str_split((string) $asciiBytes))))->toBeLessThan(128);
    expect((string) $asciiResponse->json('plain_text'))
        ->toContain('Dirección')
        ->toContain('Jamón');

    $this->getJson(route('ventas.ticket-escpos', ['venta' => $venta, 'encoding' => 'gbk']))
        ->assertUnprocessable();
});

test('el endpoint ESC/POS tambien responde por POST y respeta autenticacion y permisos', function () {
    $owner = User::factory()->create();
    $owner->syncRoles([]);
    $venta = Venta::factory()->for($owner, 'user')->create([
        'owner_id' => $owner->getOwnerId(),
    ]);

    $this->get(route('ventas.ticket-escpos', $venta))
        ->assertRedirect(route('login'));

    $this->actingAs($owner)
        ->getJson(route('ventas.ticket-escpos', $venta))
        ->assertForbidden();

    $owner->givePermissionTo(Permission::findOrCreate('ventas.ventas.viewAny'));

    $this->actingAs($owner)
        ->postJson(route('ventas.ticket-escpos', $venta))
        ->assertOk()
        ->assertJsonPath('columns', 32)
        ->assertJsonPath('paper_width_mm', 58);

    $this->actingAs($owner)
        ->get(route('ventas.ticket', $venta))
        ->assertOk();
});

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
