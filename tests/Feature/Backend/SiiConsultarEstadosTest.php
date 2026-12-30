<?php

use App\Models\DteEnvio;
use App\Models\User;
use App\Services\Sii\SiiSoapClient;
use App\Services\SiiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('updates pending DteEnvio status from SII TrackID response', function () {
    $owner = User::factory()->create();

    $envio = DteEnvio::create([
        'owner_id' => $owner->id,
        'rut_emisor' => '76123456-7',
        'rut_receptor_sii' => '60803000-K',
        'xml_sobre' => '<EnvioDTE/>',
        'track_id' => '99887766',
        'estado' => 'pendiente',
        'ambiente' => 'produccion',
    ]);

    $siiService = Mockery::mock(SiiService::class);
    $siiService->shouldReceive('getTokenForOwner')
        ->once()
        ->with($owner->id, 'produccion')
        ->andReturn('MOCK-TOKEN');
    $this->app->instance(SiiService::class, $siiService);

    $soapClient = Mockery::mock(SiiSoapClient::class);
    $soapClient->shouldReceive('consultarEstadoEnvio')
        ->once()
        ->with('https://palena.sii.cl/DTEWS/QueryEstUp.jws', 'MOCK-TOKEN', '76123456-7', '99887766')
        ->andReturn([
            'estado' => 'EPR',
            'glosa' => 'Envio Procesado',
            'xml' => '<RESPUESTA><ESTADO>EPR</ESTADO></RESPUESTA>',
        ]);
    $this->app->instance(SiiSoapClient::class, $soapClient);

    $this->artisan('sii:consultar-estados')
        ->assertSuccessful();

    expect($envio->fresh()->estado)->toBe('aceptado');
    expect($envio->fresh()->respuesta_at)->not->toBeNull();
});
