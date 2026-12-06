<?php

namespace App\Services\Sii;

use App\Support\ChileanRut;
use DOMDocument;
use DOMElement;
use RuntimeException;
use SimpleXMLElement;

class DteSigner
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';

    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    public function firmarDte(string $xml, string $pfxPath, string $pfxPassword = ''): string
    {
        return $this->firmar($xml, 'Documento', $pfxPath, $pfxPassword);
    }

    public function firmarSobre(string $xml, string $pfxPath, string $pfxPassword): string
    {
        return $this->firmar($xml, 'SetDTE', $pfxPath, $pfxPassword);
    }

    public function rutFirmante(string $path, string $password): string
    {
        $certificado = openssl_x509_parse($this->leerCertificado($path, $password)['cert']);
        $rut = strtoupper((string) ($certificado['subject']['serialNumber'] ?? ''));
        if (preg_match('/1\.3\.6\.1\.4\.1\.8321\.1\s*:+\s*([0-9.]+-[0-9Kk])(?=,|$)/', $certificado['extensions']['subjectAltName'] ?? '', $coincidencia)) {
            $rut = $coincidencia[1];
        }

        if (! ChileanRut::validate($rut)) {
            throw new RuntimeException('El certificado digital no identifica un RUT firmante válido.');
        }

        return str_replace('.', '', ChileanRut::format($rut));
    }

    private function firmar(string $xml, string $nodo, string $path, string $password): string
    {
        $certs = $this->leerCertificado($path, $password);
        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET);
        $target = $dom->getElementsByTagName($nodo)->item(0);

        if (! $target instanceof DOMElement || ! $target->hasAttribute('ID')) {
            throw new RuntimeException("El XML no contiene un nodo {$nodo} con ID.");
        }

        $signature = $dom->createElementNS(self::DS, 'Signature');
        $dom->documentElement->appendChild($signature);
        $signedInfo = $this->agregar($signature, 'SignedInfo');
        $this->agregar($signedInfo, 'CanonicalizationMethod')->setAttribute('Algorithm', self::C14N);
        $this->agregar($signedInfo, 'SignatureMethod')->setAttribute('Algorithm', self::DS.'rsa-sha1');
        $reference = $this->agregar($signedInfo, 'Reference');
        $reference->setAttribute('URI', '#'.$target->getAttribute('ID'));
        $transforms = $this->agregar($reference, 'Transforms');
        $this->agregar($transforms, 'Transform')->setAttribute('Algorithm', self::C14N);
        $this->agregar($reference, 'DigestMethod')->setAttribute('Algorithm', self::DS.'sha1');
        $this->agregar($reference, 'DigestValue');
        $this->agregar($signature, 'SignatureValue');

        $keyInfo = $this->agregar($signature, 'KeyInfo');
        $rsa = openssl_pkey_get_details(openssl_pkey_get_private($certs['pkey']))['rsa'] ?? null;
        if (! $rsa) {
            throw new RuntimeException('El certificado digital debe usar una clave RSA.');
        }

        $keyValue = $this->agregar($this->agregar($keyInfo, 'KeyValue'), 'RSAKeyValue');
        $this->agregar($keyValue, 'Modulus', base64_encode($rsa['n']));
        $this->agregar($keyValue, 'Exponent', base64_encode($rsa['e']));
        $x509Data = $this->agregar($keyInfo, 'X509Data');
        $this->agregar($x509Data, 'X509Certificate', preg_replace('/-----[^-]+-----|\s+/', '', $certs['cert']));

        $dom->loadXML($dom->saveXML(), LIBXML_NONET);
        $target = $dom->getElementsByTagName($nodo)->item(0);
        $signature = $dom->documentElement->lastElementChild;
        $signature->getElementsByTagNameNS(self::DS, 'DigestValue')->item(0)->textContent = base64_encode(sha1($target->C14N(), true));
        $signedInfo = $signature->getElementsByTagNameNS(self::DS, 'SignedInfo')->item(0);
        $signature->getElementsByTagNameNS(self::DS, 'SignatureValue')->item(0)->textContent = $this->firmaRsa($signedInfo->C14N(), $certs['pkey']);

        return $dom->saveXML();
    }

    public function generarTed(SimpleXMLElement $xml, string $xmlCaf): string
    {
        $caf = @simplexml_load_string($xmlCaf, SimpleXMLElement::class, LIBXML_NONET);
        $documento = $xml->Documento;
        $encabezado = $documento->Encabezado;
        $idDoc = $encabezado->IdDoc;
        $emisor = (string) $encabezado->Emisor->RUTEmisor;
        $folio = (int) $idDoc->Folio;
        $fecha = (string) $idDoc->FchEmis;

        if (! $caf || ! isset($caf->CAF->FRMA, $caf->RSASK)
            || str_replace('.', '', ChileanRut::format((string) $caf->CAF->DA->RE)) !== $emisor
            || (int) $caf->CAF->DA->TD !== (int) $idDoc->TipoDTE
            || $folio < (int) $caf->CAF->DA->RNG->D || $folio > (int) $caf->CAF->DA->RNG->H
            || $fecha < (string) $caf->CAF->DA->FA) {
            throw new RuntimeException('El CAF no puede timbrar este DTE.');
        }

        $ted = new SimpleXMLElement('<TED version="1.0"><DD/></TED>');
        $dd = $ted->DD;
        $campos = [
            'RE' => $emisor,
            'TD' => (string) $idDoc->TipoDTE,
            'F' => (string) $folio,
            'FE' => $fecha,
            'RR' => (string) $encabezado->Receptor->RUTRecep,
            'RSR' => mb_substr((string) $encabezado->Receptor->RznSocRecep, 0, 40),
            'MNT' => (string) $encabezado->Totales->MntTotal,
            'IT1' => mb_substr((string) $documento->Detalle[0]->NmbItem, 0, 40),
        ];

        foreach ($campos as $campo => $valor) {
            $dd->addChild($campo, htmlspecialchars($valor, ENT_XML1, 'UTF-8'));
        }

        $ddNode = dom_import_simplexml($dd);
        $cafNode = dom_import_simplexml($caf->CAF);
        $ddNode->appendChild($ddNode->ownerDocument->importNode($cafNode, true));
        $dd->addChild('TSTED', now('America/Santiago')->format('Y-m-d\TH:i:s'));
        $ddXml = preg_replace('/>\s+</', '><', $ddNode->ownerDocument->saveXML($ddNode));
        $clave = openssl_pkey_get_private(trim((string) $caf->RSASK));
        $rsa = $clave ? openssl_pkey_get_details($clave)['rsa'] ?? null : null;
        if (! $rsa || base64_decode((string) $caf->CAF->DA->RSAPK->M, true) !== $rsa['n']
            || base64_decode((string) $caf->CAF->DA->RSAPK->E, true) !== $rsa['e']) {
            throw new RuntimeException('La clave privada del CAF no corresponde a su clave pública.');
        }

        $firma = $this->firmaRsa(mb_convert_encoding($ddXml, 'ISO-8859-1', 'UTF-8'), trim((string) $caf->RSASK));

        return '<TED version="1.0">'.$ddXml.'<FRMT algoritmo="SHA1withRSA">'.$firma.'</FRMT></TED>';
    }

    /** @return array{cert: string, pkey: string} */
    private function leerCertificado(string $path, string $password): array
    {
        if (! is_readable($path) || ! openssl_pkcs12_read(file_get_contents($path), $certs, $password)
            || empty($certs['cert']) || empty($certs['pkey'])) {
            throw new RuntimeException('No se pudo leer el certificado digital de la empresa.');
        }

        $vigencia = openssl_x509_parse($certs['cert']);
        if (! $vigencia || $vigencia['validFrom_time_t'] > now()->timestamp || $vigencia['validTo_time_t'] <= now()->timestamp) {
            throw new RuntimeException('El certificado digital de la empresa está fuera de vigencia.');
        }

        return $certs;
    }

    private function firmaRsa(string $contenido, string $clave): string
    {
        $key = openssl_pkey_get_private($clave);
        if (! $key || ! openssl_sign($contenido, $firma, $key, OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('No fue posible firmar el XML tributario.');
        }

        return base64_encode($firma);
    }

    private function agregar(DOMElement $padre, string $nombre, ?string $valor = null): DOMElement
    {
        $dom = $padre->ownerDocument;
        $elemento = $dom->createElementNS(self::DS, $nombre);
        if ($valor !== null) {
            $elemento->appendChild($dom->createTextNode($valor));
        }

        return $padre->appendChild($elemento);
    }
}
