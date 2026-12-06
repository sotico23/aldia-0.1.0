<?php

use App\Models\CafFolio;
use App\Models\Cliente;
use App\Models\ConfiguracionSii;
use App\Models\DetalleVenta;
use App\Models\DteDocumento;
use App\Models\DteEnvio;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    config([
        'sii.urls.certificacion.semilla' => 'https://cert.example.test/seed',
        'sii.urls.certificacion.token' => 'https://cert.example.test/token',
        'sii.urls.certificacion.envio_dte' => 'https://cert.example.test/upload',
    ]);
    $this->owner = User::factory()->create();
    $this->owner->syncRoles([]);
    $this->owner->givePermissionTo(
        Permission::findOrCreate('finanzas.sii.viewAny'),
        Permission::findOrCreate('finanzas.sii.create'),
    );
    $this->actingAs($this->owner);

    $disk = Storage::disk('local');
    $disk->put('sii-openssl.cnf', "[req]\ndistinguished_name = dn\n[dn]\n");
    $options = ['config' => $disk->path('sii-openssl.cnf'), 'private_key_bits' => 1024];
    $key = openssl_pkey_new($options);
    $request = openssl_csr_new(['commonName' => 'Certificación', 'serialNumber' => '11111111-1'], $key, $options);
    $cert = openssl_csr_sign($request, null, $key, 2, $options);
    expect(openssl_pkcs12_export($cert, $pfx, $key, 'test-password'))->toBeTrue();
    $disk->put('tenant.pfx', $pfx);
    $this->cert = $cert;

    $this->configuracion = ConfiguracionSii::create([
        'owner_id' => $this->owner->id, 'ambiente' => 'certificacion',
        'rut' => '12.345.678-5', 'razon_social' => 'Emisión & Cía', 'giro' => 'Comercio',
        'acteco' => 620100, 'direccion' => 'Av. Principal 123', 'comuna' => 'Santiago', 'ciudad' => 'Santiago',
        'resolucion_numero' => 0, 'resolucion_fecha' => '2020-01-01',
        'certificado_path' => 'tenant.pfx', 'certificado_password' => 'test-password',
    ]);
    $cliente = Cliente::factory()->create([
        'owner_id' => $this->owner->id, 'rut' => '11111111-1', 'nombre' => 'Receptor & Cía',
        'giro' => 'Comercio', 'direccion' => 'Otra avenida 456', 'comuna' => 'Santiago',
    ]);
    $this->venta = Venta::factory()->create([
        'owner_id' => $this->owner->id, 'user_id' => $this->owner->id, 'cliente_id' => $cliente->id,
        'tipo_documento' => 'factura', 'estado' => 'pagada', 'fecha' => now('America/Santiago')->toDateString(),
        'currency' => 'CLP', 'subtotal' => 2000, 'iva' => 361, 'total' => 2261, 'monto_descuento' => 100,
    ]);
    $producto = Producto::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'Café & té']);
    DetalleVenta::factory()->create([
        'venta_id' => $this->venta->id, 'owner_id' => $this->owner->id, 'producto_id' => $producto->id,
        'cantidad' => 2, 'precio_unitario' => 1000, 'subtotal' => 2000,
    ]);

    $cafKey = openssl_pkey_new($options);
    openssl_pkey_export($cafKey, $privateKey, null, $options);
    $details = openssl_pkey_get_details($cafKey);
    $this->cafPublicKey = $details['key'];
    $modulus = base64_encode($details['rsa']['n']);
    $exponent = base64_encode($details['rsa']['e']);
    $fecha = now('America/Santiago')->subDay()->toDateString();
    $xml = '<AUTORIZACION><CAF version="1.0"><DA><RE>12345678-5</RE><RS>Emisor</RS><TD>33</TD>'
        ."<RNG><D>8</D><H>10</H></RNG><FA>{$fecha}</FA><RSAPK><M>{$modulus}</M><E>{$exponent}</E></RSAPK><IDK>100</IDK>"
        .'</DA><FRMA algoritmo="SHA1withRSA">dGVzdA==</FRMA></CAF><RSASK>'.$privateKey.'</RSASK></AUTORIZACION>';
    $this->caf = CafFolio::create([
        'owner_id' => $this->owner->id, 'tipo_documento' => 33, 'folio_desde' => 8, 'folio_hasta' => 10,
        'folio_siguiente' => 8, 'ambiente' => 'certificacion', 'xml_caf' => $xml,
        'fecha_vencimiento' => now()->addMonth()->toDateString(),
    ]);
});

function fakeSiiDteTransport(string $status = '0', bool $timeout = false): void
{
    $soap = fn (string $operation, string $xml): string => '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
        ."<{$operation}Return>".htmlspecialchars($xml, ENT_XML1)."</{$operation}Return>"
        .'</soap:Body></soap:Envelope>';

    Http::fake([
        'https://cert.example.test/seed' => Http::response($soap('getSeed', '<RESP><SEMILLA>123</SEMILLA><ESTADO>00</ESTADO></RESP>')),
        'https://cert.example.test/token' => Http::response($soap('getToken', '<RESP><TOKEN>test-token</TOKEN><ESTADO>00</ESTADO></RESP>')),
        'https://cert.example.test/upload' => function () use ($status, $timeout) {
            if ($timeout) {
                throw new ConnectionException('timeout');
            }

            return Http::response("<RECEPCIONDTE><STATUS>{$status}</STATUS><TRACKID>12345</TRACKID></RECEPCIONDTE>");
        },
    ]);
}

test('SII signs and sends one type 33 DTE from a sale and records the track ID', function () {
    $this->withoutExceptionHandling();
    fakeSiiDteTransport();

    $url = route('sii.ventas.emitir', $this->venta);
    $this->post($url)->assertRedirect(route('sii.documentos'))->assertSessionHas('success');
    $this->post($url)->assertRedirect(route('sii.documentos'))->assertSessionHas('success');
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://cert.example.test/upload'
        && $request->hasHeader('Cookie', 'TOKEN=test-token')
        && str_contains($request->body(), 'ISO-8859-1')
        && str_contains($request->body(), '<RutEnvia>11111111-1</RutEnvia>'));

    $dte = DteDocumento::sole();
    $envio = $dte->envio;
    expect($dte->toArray())->toMatchArray([
        'modelo_origen' => 'Venta', 'origen_id' => $this->venta->id, 'tipo_documento' => 33,
        'ambiente' => 'certificacion', 'folio' => 8, 'estado' => 'enviado', 'track_id' => '12345',
        'monto_neto' => 1900, 'monto_iva' => 361, 'monto_total' => 2261,
    ])->and($envio->track_id)->toBe('12345')
        ->and($envio->respuesta_sii)->toContain('<STATUS>0</STATUS>')
        ->and($this->caf->fresh()->folio_siguiente)->toBe(9)
        ->and($this->venta->fresh()->folio)->toEqual(8);

    $xml = new DOMDocument;
    $request = Http::recorded(fn (Request $request) => $request->url() === 'https://cert.example.test/upload')->sole()[0];
    expect(preg_match('/<\?xml .*?<\/EnvioDTE>/s', $request->body(), $sobreEnviado))->toBe(1);
    $xml->loadXML($sobreEnviado[0]);
    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('sii', 'http://www.sii.cl/SiiDte');
    $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
    foreach ($xpath->query('//ds:Signature') as $signature) {
        $info = $xpath->query('ds:SignedInfo', $signature)->item(0);
        $value = $xpath->evaluate('string(ds:SignatureValue)', $signature);
        $id = substr($xpath->evaluate('string(ds:Reference/@URI)', $info), 1);
        $node = $xpath->query("//*[@ID='{$id}']")->item(0);
        expect(openssl_verify($info->C14N(), base64_decode($value), $this->cert, OPENSSL_ALGO_SHA1))->toBe(1)
            ->and($xpath->evaluate('string(ds:Reference/ds:DigestValue)', $info))->toBe(base64_encode(sha1($node->C14N(), true)));
    }
    expect($xpath->query('//ds:Signature')->length)->toBe(2)
        ->and($xpath->evaluate('string(//sii:TED/sii:DD/sii:RR)'))->toBe('11111111-1')
        ->and($xpath->evaluate('string(//sii:TED/sii:DD/sii:IT1)'))->toBe('Café & té');

    $ted = new DOMDocument;
    $ted->loadXML($dte->ted);
    $dd = $ted->saveXML($ted->getElementsByTagName('DD')->item(0));
    $frmt = $ted->getElementsByTagName('FRMT')->item(0)->textContent;
    expect(openssl_verify(mb_convert_encoding($dd, 'ISO-8859-1', 'UTF-8'), base64_decode($frmt), $this->cafPublicKey, OPENSSL_ALGO_SHA1))->toBe(1);
});

test('SII does not consume a folio or send a request if DTE preparation fails', function (string $failure) {
    Http::fake();

    match ($failure) {
        'wrong environment' => $this->caf->update(['ambiente' => 'produccion']),
        'invalid sale' => $this->venta->update(['total' => 1]),
        'invalid certificate' => $this->configuracion->update(['certificado_password' => 'incorrecta']),
        'invalid CAF key' => $this->caf->update(['xml_caf' => str_replace('<RSASK>', '<RSASK>invalid-', $this->caf->xml_caf)]),
        'production configuration' => $this->configuracion->update(['ambiente' => 'produccion']),
    };

    $this->from(route('sii.index'))->post(route('sii.ventas.emitir', $this->venta))->assertSessionHasErrors('venta');
    Http::assertNothingSent();
    expect($this->caf->fresh()->folio_siguiente)->toBe(8)->and($this->venta->fresh()->folio)->toBeNull();
    $this->assertDatabaseCount(DteDocumento::class, 0);
    $this->assertDatabaseCount(DteEnvio::class, 0);
})->with(['wrong environment', 'invalid sale', 'invalid certificate', 'invalid CAF key', 'production configuration']);

test('SII records rejection or uncertain transmission without allocating another folio', function (bool $timeout, string $estado) {
    fakeSiiDteTransport('5', $timeout);
    $url = route('sii.ventas.emitir', $this->venta);

    $this->post($url)->assertRedirect(route('sii.documentos'))->assertSessionHas('error');
    $this->post($url)->assertRedirect(route('sii.documentos'))->assertSessionHas('error');

    $dte = DteDocumento::sole();
    expect($dte->estado)->toBe($estado)
        ->and($dte->track_id)->toBeNull()
        ->and($dte->envio->estado)->toBe($estado)
        ->and($dte->envio->respuesta_sii)->toContain($timeout ? 'No se pudo confirmar' : '<STATUS>5</STATUS>')
        ->and($this->caf->fresh()->folio_siguiente)->toBe(9);
    Http::assertSentCount($timeout ? 2 : 3);
})->with([[false, 'rechazado'], [true, 'envio_incierto']]);

test('SII rejects a sale issue request from a user without issuance permission', function () {
    Http::fake();
    $this->owner->revokePermissionTo('finanzas.sii.create');

    $this->post(route('sii.ventas.emitir', $this->venta))->assertForbidden();

    Http::assertNothingSent();
    $this->assertDatabaseCount(DteDocumento::class, 0);
    expect($this->caf->fresh()->folio_siguiente)->toBe(8);
});
