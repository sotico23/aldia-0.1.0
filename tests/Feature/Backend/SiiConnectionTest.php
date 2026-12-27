<?php

use App\Models\ConfiguracionSii;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');

    $this->owner = User::factory()->create();
    $this->owner->syncRoles([]);
    $this->owner->givePermissionTo(
        Permission::findOrCreate('finanzas.sii.viewAny'),
        Permission::findOrCreate('finanzas.sii.edit'),
    );
    $this->actingAs($this->owner);

    config([
        'sii.ambiente' => 'produccion',
        'sii.urls.certificacion.semilla' => 'https://certification.example.test/seed',
        'sii.urls.certificacion.token' => 'https://certification.example.test/token',
    ]);
});

function siiTestCertificate(): string
{
    $disk = Storage::disk('local');
    $disk->put('openssl-test.cnf', "[req]\ndistinguished_name = dn\n[dn]\n");
    $options = [
        'config' => $disk->path('openssl-test.cnf'),
        'private_key_bits' => 2048,
        'digest_alg' => 'sha256',
    ];
    $key = openssl_pkey_new($options);
    $request = openssl_csr_new(['commonName' => 'SII test'], $key, $options);
    $certificate = openssl_csr_sign($request, null, $key, 1, $options);

    expect(openssl_pkcs12_export($certificate, $content, $key, 'test-only-password'))->toBeTrue();

    return $content;
}

function siiTestResponse(string $operation, string $xml): string
{
    return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:sii="urn:sii"><soap:Body>'
        ."<sii:{$operation}Return>".htmlspecialchars($xml, ENT_XML1)."</sii:{$operation}Return>"
        .'</soap:Body></soap:Envelope>';
}

test('SII signs the seed using the tenant certificate and refreshes only its certification token', function () {
    $this->post(route('sii.config.certificado.update'), [
        'certificado' => UploadedFile::fake()->createWithContent('tenant.pfx', siiTestCertificate()),
        'password' => 'test-only-password',
    ])->assertSessionHas('success');
    $config = ConfiguracionSii::where('owner_id', $this->owner->id)->firstOrFail();
    Storage::disk('local')->assertExists($config->certificado_path);
    expect($config->getRawOriginal('certificado_password'))->not->toBe('test-only-password');
    Cache::put('sii_token', 'global-token', 60);
    Http::fake([
        'https://certification.example.test/seed' => Http::response(siiTestResponse('getSeed', '<RESPUESTA><ESTADO>00</ESTADO><SEMILLA>12345</SEMILLA></RESPUESTA>')),
        'https://certification.example.test/token' => Http::response(siiTestResponse('getToken', '<RESPUESTA><ESTADO>00</ESTADO><TOKEN>tenant-token</TOKEN></RESPUESTA>')),
    ]);

    $this->post(route('sii.token.refrescar'))->assertSessionHas('success');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://certification.example.test/token'
        && str_contains($request->body(), '<Semilla>12345</Semilla>')
        && str_contains($request->body(), '<SignatureValue>'));
    Http::assertSentCount(2);
    expect(Cache::get("sii_token:{$this->owner->id}:certificacion"))->toBe('tenant-token')
        ->and(Cache::get('sii_token'))->toBe('global-token');
});

test('SII does not make a request if the company certificate is missing', function () {
    $this->post(route('sii.token.refrescar'))->assertSessionHas('error');

    Http::assertNothingSent();
});

test('SII does not request a production token while production is disabled', function () {
    ConfiguracionSii::create([
        'owner_id' => $this->owner->id,
        'ambiente' => 'produccion',
        'certificado_path' => 'sii/tenant.pfx',
        'certificado_password' => 'test-only-password',
    ]);

    $this->post(route('sii.token.refrescar'))
        ->assertSessionHas('error', 'La conexión productiva está deshabilitada hasta completar la validación del flujo SII.');

    Http::assertNothingSent();
});

test('SII does not cache a rejected authentication response', function () {
    Storage::disk('local')->put('sii/tenant.pfx', siiTestCertificate());
    ConfiguracionSii::create([
        'owner_id' => $this->owner->id,
        'ambiente' => 'certificacion',
        'certificado_path' => 'sii/tenant.pfx',
        'certificado_password' => 'test-only-password',
    ]);
    Http::fake([
        'https://certification.example.test/seed' => Http::response(siiTestResponse('getSeed', '<RESPUESTA><SEMILLA>12345</SEMILLA></RESPUESTA>')),
        'https://certification.example.test/token' => Http::response(siiTestResponse('getToken', '<RESPUESTA><ESTADO>01</ESTADO><GLOSA>Certificate rejected</GLOSA></RESPUESTA>')),
    ]);

    $this->post(route('sii.token.refrescar'))
        ->assertSessionHas('error')
        ->assertSessionMissing('success');

    Http::assertSentCount(2);
    expect(Cache::has("sii_token:{$this->owner->id}:certificacion"))->toBeFalse();
});

test('SII handles unavailable seed endpoints and invalid SOAP responses', function (string $failure) {
    Storage::disk('local')->put('sii/tenant.pfx', siiTestCertificate());
    ConfiguracionSii::create([
        'owner_id' => $this->owner->id,
        'ambiente' => 'certificacion',
        'certificado_path' => 'sii/tenant.pfx',
        'certificado_password' => 'test-only-password',
    ]);
    $seed = match ($failure) {
        'timeout' => Http::failedConnection(),
        'unavailable' => Http::response('temporarily unavailable', 503),
        'malformed' => Http::response('<invalid'),
        'rejected' => Http::response(siiTestResponse('getSeed', '<RESPUESTA><ESTADO>01</ESTADO><SEMILLA>12345</SEMILLA></RESPUESTA>')),
    };
    Http::fake(['https://certification.example.test/seed' => $seed]);

    $this->post(route('sii.token.refrescar'))
        ->assertSessionHas('error')
        ->assertSessionMissing('success');

    Http::assertNotSent(fn (Request $request) => $request->url() === 'https://certification.example.test/token');
    expect(Cache::has("sii_token:{$this->owner->id}:certificacion"))->toBeFalse();
})->with(['timeout', 'unavailable', 'malformed', 'rejected']);
