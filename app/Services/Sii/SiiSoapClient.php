<?php

namespace App\Services\Sii;

use Exception;
use Illuminate\Support\Facades\Http;

/**
 * Cliente para interactuar con los Web Services del SII (SII de Chile).
 * Maneja Autenticación (Semilla -> Token) y Envío de DTEs.
 */
class SiiSoapClient
{
    /**
     * Obtiene una Semilla (Seed) del SII para iniciar la autenticación vía SOAP 1.1.
     */
    public function getSeed(string $url): string
    {
        $soapEnvelope = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:def="http://DefaultNamespace">
   <soapenv:Header/>
   <soapenv:Body>
      <def:getSeed/>
   </soapenv:Body>
</soapenv:Envelope>
XML;

        $response = Http::timeout(15)->connectTimeout(5)->withHeaders([
            'Content-Type' => 'text/xml; charset=utf-8',
            'SOAPAction' => '""',
        ])->withBody($soapEnvelope, 'text/xml; charset=utf-8')->post($url);

        if ($response->failed()) {
            throw new Exception('Error al conectar con el SII para obtener semilla: '.$response->body());
        }

        $innerXml = $this->extractSoapReturnXml($response->body(), 'getSeedReturn');
        $semilla = (string) ($innerXml->xpath('//SEMILLA')[0] ?? $innerXml->RETORNO->SEMILLA ?? '');

        if ($semilla === '') {
            throw new Exception('Respuesta del SII inválida al obtener semilla: '.$response->body());
        }

        return $semilla;
    }

    /**
     * Obtiene un Token de sesión (Token) enviando la semilla firmada vía SOAP 1.1.
     *
     * @param  string  $url  URL del endpoint getToken
     * @param  string  $signedSeedXml  XML <getToken><item><semilla>...</semilla></item></getToken> firmado
     */
    public function getToken(string $url, string $signedSeedXml): string
    {
        $safeSeedXml = str_replace(']]>', ']]]]><![CDATA[>', $signedSeedXml);
        $soapEnvelope = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:def="http://DefaultNamespace">
   <soapenv:Header/>
   <soapenv:Body>
      <def:getToken>
         <def:pszXml><![CDATA[{$safeSeedXml}]]></def:pszXml>
      </def:getToken>
   </soapenv:Body>
</soapenv:Envelope>
XML;

        $response = Http::timeout(15)->connectTimeout(5)->withHeaders([
            'Content-Type' => 'text/xml; charset=utf-8',
            'SOAPAction' => '""',
        ])->withBody($soapEnvelope, 'text/xml; charset=utf-8')->post($url);

        if ($response->failed()) {
            throw new Exception('Error al conectar con el SII para obtener token: '.$response->body());
        }

        $innerXml = $this->extractSoapReturnXml($response->body(), 'getTokenReturn');
        $token = (string) ($innerXml->xpath('//TOKEN')[0] ?? $innerXml->RETORNO->TOKEN ?? '');

        if ($token === '') {
            $glosa = (string) ($innerXml->xpath('//GLOSA')[0] ?? $innerXml->RETORNO->GLOSA ?? 'Error desconocido');
            throw new Exception("SII denegó el token: {$glosa}");
        }

        return $token;
    }

    private function extractSoapReturnXml(string $soapBody, string $returnTag): \SimpleXMLElement
    {
        $soap = @simplexml_load_string($soapBody, \SimpleXMLElement::class, LIBXML_NONET);
        if ($soap === false) {
            throw new Exception('Respuesta SOAP del SII inválida.');
        }

        $nodes = $soap->xpath("//*[local-name()='{$returnTag}']");
        $rawInner = isset($nodes[0]) ? trim((string) $nodes[0]) : '';

        if ($rawInner === '') {
            throw new Exception("Respuesta SOAP del SII sin nodo {$returnTag}.");
        }

        $inner = @simplexml_load_string($rawInner, \SimpleXMLElement::class, LIBXML_NONET);
        if ($inner === false) {
            throw new Exception("XML interno inválido en {$returnTag}.");
        }

        return $inner;
    }

    /**
     * Envía un sobre (EnvioDTE) al SII.
     *
     * @param  string  $url  URL del endpoint de recepción
     * @param  string  $token  Token de autenticación obtenido previamente
     * @param  string  $rutEmisor  RUT de la empresa (sin puntos, con guión)
     * @param  string  $rutEnvia  RUT de la persona que firma (vínculo certificado)
     * @param  string  $xmlSobre  XML del sobre <EnvioDTE> firmado
     * @param  string  $fileName  Nombre sugerido para el archivo
     */
    public function enviarSobre(
        string $url,
        string $token,
        string $rutEmisor,
        string $rutEnvia,
        string $xmlSobre,
        string $fileName = 'envio.xml'
    ): array {
        // El SII usa multipart/form-data para la subida del sobre
        // RUTs deben ir separados por componente (Cuerpo y DV)
        [$rutCompanyCorp, $rutCompanyDv] = explode('-', $rutEmisor);
        [$rutSenderCorp, $rutSenderDv] = explode('-', $rutEnvia);

        $response = Http::timeout(30)->connectTimeout(5)->withoutRedirecting()->withHeaders([
            'Cookie' => "TOKEN={$token}", // Autenticación vía Cookie
            'User-Agent' => 'Mozilla/4.0 (compatible; PROYECTO ERP ALDIA)',
        ])->asMultipart()
            ->post($url, [
                [
                    'name' => 'rutSender',
                    'contents' => $rutSenderCorp,
                ],
                [
                    'name' => 'dvSender',
                    'contents' => $rutSenderDv,
                ],
                [
                    'name' => 'rutCompany',
                    'contents' => $rutCompanyCorp,
                ],
                [
                    'name' => 'dvCompany',
                    'contents' => $rutCompanyDv,
                ],
                [
                    'name' => 'archivo',
                    'contents' => $xmlSobre,
                    'filename' => $fileName,
                    'headers' => ['Content-Type' => 'text/xml'],
                ],
            ]);

        if (! $response->successful()) {
            throw new Exception('Error de conexión al enviar sobre al SII: '.$response->status());
        }

        $xml = @simplexml_load_string($response->body(), \SimpleXMLElement::class, LIBXML_NONET);
        $status = $xml === false ? '' : trim((string) $xml->STATUS);
        if (! ctype_digit($status) || strlen($status) > 10) {
            throw new Exception('La respuesta del SII carece de un estado de recepción válido.');
        }

        // Si el estado es 0, el envío fue recibido correctamente y entrega un TrackID
        $xmlRespuesta = dom_import_simplexml($xml)->ownerDocument;
        $xmlRespuesta->encoding = 'UTF-8';

        return [
            'status' => $status,
            'track_id' => (string) $xml->TRACKID,
            'response' => $xmlRespuesta->saveXML(),
        ];
    }

    /**
     * Consulta el estado de un envío (TrackID) en el SII vía SOAP 1.1 (QueryEstUp).
     *
     * @return array{estado: string, glosa: string, xml: string}
     */
    public function consultarEstadoEnvio(string $url, string $token, string $rutEmisor, string $trackId): array
    {
        [$rutCorp, $rutDv] = explode('-', $rutEmisor);

        $soapEnvelope = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:def="http://DefaultNamespace">
   <soapenv:Header/>
   <soapenv:Body>
      <def:getEstUp>
         <def:RutCompania>{$rutCorp}</def:RutCompania>
         <def:DvCompania>{$rutDv}</def:DvCompania>
         <def:TrackId>{$trackId}</def:TrackId>
         <def:Token>{$token}</def:Token>
      </def:getEstUp>
   </soapenv:Body>
</soapenv:Envelope>
XML;

        $response = Http::timeout(15)->connectTimeout(5)->withHeaders([
            'Content-Type' => 'text/xml; charset=utf-8',
            'SOAPAction' => '""',
            'Cookie' => "TOKEN={$token}",
        ])->withBody($soapEnvelope, 'text/xml; charset=utf-8')->post($url);

        if ($response->failed()) {
            throw new Exception('Error al consultar estado de envío en el SII: '.$response->status());
        }

        $innerXml = $this->extractSoapReturnXml($response->body(), 'getEstUpReturn');
        $estado = (string) ($innerXml->xpath('//ESTADO')[0] ?? '');
        $glosa = (string) ($innerXml->xpath('//GLOSA')[0] ?? '');

        return [
            'estado' => $estado,
            'glosa' => $glosa,
            'xml' => $innerXml->asXML() ?: '',
        ];
    }
}
