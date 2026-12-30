<?php

use App\Services\Sii\SiiSoapClient;
use Illuminate\Support\Facades\Http;

it('parses seed from SII SOAP 1.1 response', function () {
    $inner = '<SII:RESPUESTA xmlns:SII="http://www.sii.cl/XMLSchema"><SII:RESP_BODY><SEMILLA>0123456789</SEMILLA></SII:RESP_BODY></SII:RESPUESTA>';
    $soap = '<?xml version="1.0" encoding="UTF-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><getSeedResponse><getSeedReturn><![CDATA['.$inner.']]></getSeedReturn></getSeedResponse></soapenv:Body></soapenv:Envelope>';

    Http::fake([
        '*' => Http::response($soap, 200, ['Content-Type' => 'text/xml']),
    ]);

    $seed = app(SiiSoapClient::class)->getSeed('https://maullin.sii.cl/DTEWS/CrSeed.jws');

    expect($seed)->toBe('0123456789');
});

it('parses token from SII SOAP 1.1 response', function () {
    $inner = '<SII:RESPUESTA xmlns:SII="http://www.sii.cl/XMLSchema"><SII:RESP_BODY><TOKEN>TOKEN-ABC-123</TOKEN></SII:RESP_BODY></SII:RESPUESTA>';
    $soap = '<?xml version="1.0" encoding="UTF-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><getTokenResponse><getTokenReturn><![CDATA['.$inner.']]></getTokenReturn></getTokenResponse></soapenv:Body></soapenv:Envelope>';

    Http::fake([
        '*' => Http::response($soap, 200, ['Content-Type' => 'text/xml']),
    ]);

    $token = app(SiiSoapClient::class)->getToken('https://maullin.sii.cl/DTEWS/GetTokenFromSeed.jws', '<getToken/>');

    expect($token)->toBe('TOKEN-ABC-123');
});
