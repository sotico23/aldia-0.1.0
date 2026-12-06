<?php

namespace App\Services\Sii;

use App\Models\ConfiguracionSii;
use App\Models\DteDocumento;
use App\Models\DteEnvio;
use App\Models\Factura;
use App\Models\Venta;
use App\Services\SiiService;
use App\Support\ChileanRut;
use DOMDocument;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Orquestador principal para la integración con el SII.
 * Coordina la generación, firma y envío de documentos.
 */
class FacturacionSiiService
{
    public function __construct(
        private DteXmlGenerator $xmlGenerator,
        private DteSigner $signer,
        private CafManager $cafManager,
        private SiiSoapClient $soapClient, private SiiService $siiService
    ) {}

    /**
     * Procesa una Factura del ERP para convertirla en DTE y enviarla al SII.
     */
    public function procesarFactura(Factura $factura): DteDocumento
    {
        return DB::transaction(function () use ($factura) {
            $ownerId = $factura->owner_id;

            // 0. Validar configuración del emisor
            $config = ConfiguracionSii::where('owner_id', $ownerId)->first();
            if (! $config) {
                throw new Exception('Debe configurar los datos del emisor (SII) antes de facturar.');
            }

            // 1. Obtener folio disponible
            $ambiente = $config->ambiente ?? 'certificacion';
            $infoFolio = $this->cafManager->obtenerSiguienteFolio(33, $ownerId, $ambiente);
            $folio = $infoFolio['folio'];
            $caf = $infoFolio['caf'];

            // 2. Preparar datos para el XML
            $datosDte = $this->mapearDatosFactura($factura, $folio);

            // 3. Generar XML base (Sin firma)
            $xmlUnsigned = $this->xmlGenerator->generar($datosDte, 33);

            // 4. Firmar XML
            $pfxPath = storage_path('app/private/'.config('sii.certificado.ruta'));
            $pfxPass = config('sii.certificado.clave');
            $xmlSigned = $this->signer->firmarDte($xmlUnsigned, $pfxPath, $pfxPass);

            // 5. Generar y agregar TED (Timbre)
            // Nota: Para simplificar, en esta fase el TED se agrega dentro del signer o generator
            // pero requiere el XML firmado y el CAF.

            // 6. Registrar DteDocumento en BD
            $dte = DteDocumento::create([
                'owner_id' => $ownerId,
                'modelo_origen' => 'Factura',
                'origen_id' => $factura->id,
                'tipo_documento' => 33,
                'folio' => $folio,
                'caf_folio_id' => $caf->id,
                'rut_emisor' => $datosDte['rut_emisor'],
                'rut_receptor' => $datosDte['rut_receptor'],
                'razon_social_receptor' => $datosDte['razon_social_receptor'],
                'monto_neto' => (int) $factura->subtotal,
                'monto_iva' => (int) $factura->impuesto,
                'monto_total' => (int) $factura->total,
                'xml_sin_firma' => $xmlUnsigned,
                'xml_firmado' => $xmlSigned,
                'estado' => 'firmado',
                'ambiente' => $ambiente,
            ]);

            return $dte;
        });
    }

    public function procesarVenta(Venta $venta, int $tipoDte = 33): DteDocumento
    {
        [$dte, $config, $rutFirmante] = DB::transaction(function () use ($venta, $tipoDte): array {
            $venta = Venta::query()->lockForUpdate()->findOrFail($venta->id);
            $ownerId = $venta->owner_id;
            $existente = DteDocumento::where('owner_id', $ownerId)
                ->where('modelo_origen', 'Venta')->where('origen_id', $venta->id)
                ->where('tipo_documento', 33)->where('ambiente', 'certificacion')->first();

            if ($existente) {
                return [$existente, null, null];
            }

            $config = ConfiguracionSii::where('owner_id', $ownerId)->first();
            if (! $config || ($config->ambiente ?? 'certificacion') !== 'certificacion' || $tipoDte !== 33) {
                $this->errorVenta('La emisión tipo 33 requiere una empresa en ambiente de certificación.');
            }

            $datos = $this->mapearDatosVenta($venta, $config);
            $path = Storage::disk('local')->path($config->certificado_path);
            $password = $config->certificado_password ?? '';
            $rutFirmante = $this->signer->rutFirmante($path, $password);
            ['folio' => $folio, 'caf' => $caf] = $this->cafManager->obtenerSiguienteFolio(33, $ownerId, 'certificacion');

            $xmlBase = $this->xmlGenerator->generar($datos + ['folio' => $folio]);
            $documento = new DOMDocument;
            $documento->loadXML($xmlBase, LIBXML_NONET);
            $tedXml = $this->signer->generarTed(simplexml_import_dom($documento), $caf->xml_caf);
            $ted = $documento->getElementsByTagName('TED')->item(0);
            $fragmento = $documento->createDocumentFragment();
            if (! $fragmento->appendXML($tedXml)) {
                throw new RuntimeException('No se pudo insertar el timbre electrónico.');
            }
            $ted->parentNode->replaceChild($fragmento, $ted);
            $documento->getElementsByTagName('Documento')->item(0)->appendChild(
                $documento->createElement('TmstFirma', now('America/Santiago')->format('Y-m-d\TH:i:s'))
            );
            $xml = $documento->saveXML();
            $firmado = $this->signer->firmarDte($xml, $path, $password);
            $sobre = $this->signer->firmarSobre($this->construirSobre($firmado, $config, $datos['rut_emisor'], $rutFirmante), $path, $password);

            $envio = DteEnvio::create([
                'owner_id' => $ownerId,
                'rut_emisor' => $datos['rut_emisor'],
                'xml_sobre' => $sobre,
                'estado' => 'pendiente',
                'ambiente' => 'certificacion',
            ]);
            $dte = DteDocumento::create([
                'owner_id' => $ownerId,
                'modelo_origen' => 'Venta',
                'origen_id' => $venta->id,
                'tipo_documento' => 33,
                'folio' => $folio,
                'caf_folio_id' => $caf->id,
                'dte_envio_id' => $envio->id,
                'rut_emisor' => $datos['rut_emisor'],
                'rut_receptor' => $datos['rut_receptor'],
                'razon_social_receptor' => $datos['razon_social_receptor'],
                'giro_receptor' => $datos['giro_receptor'],
                'direccion_receptor' => $datos['direccion_receptor'],
                'comuna_receptor' => $datos['comuna_receptor'],
                'monto_neto' => $datos['monto_neto'],
                'monto_iva' => $datos['monto_iva'],
                'monto_total' => $datos['monto_total'],
                'xml_sin_firma' => $xml,
                'xml_firmado' => $firmado,
                'ted' => $tedXml,
                'estado' => 'firmado',
                'ambiente' => 'certificacion',
            ]);
            $venta->update(['folio' => $folio, 'tipo_dte' => 33]);

            return [$dte, $config, $rutFirmante];
        });

        if ($config) {
            $this->enviarAlSii($dte, $config, $rutFirmante);
        }

        return $dte->refresh();
    }

    private function enviarAlSii(DteDocumento $dte, ConfiguracionSii $config, string $rutFirmante): void
    {
        $envio = $dte->envio;
        try {
            $token = $this->siiService->refrescarToken($config);
        } catch (Exception $exception) {
            Log::warning('Falló la autenticación para un envío DTE.', ['dte_id' => $dte->id, 'exception_type' => $exception::class]);
            $this->registrarResultado($dte, $envio, 'error', 'Falló la autenticación con el SII.');

            return;
        }

        DB::transaction(function () use ($envio, $dte): void {
            $envio->update(['estado' => 'enviando', 'enviado_at' => now()]);
            $dte->update(['estado' => 'enviando']);
        });

        try {
            $sobre = new DOMDocument;
            $sobre->loadXML($envio->xml_sobre, LIBXML_NONET);
            $sobre->encoding = 'ISO-8859-1';
            $resultado = $this->soapClient->enviarSobre(
                config('sii.urls.certificacion.envio_dte'),
                $token,
                $dte->rut_emisor,
                $rutFirmante,
                $sobre->saveXML(),
            );
        } catch (Exception $exception) {
            Log::warning('Recepción de un envío DTE sin confirmar.', ['dte_id' => $dte->id, 'exception_type' => $exception::class]);
            $this->registrarResultado($dte, $envio, 'envio_incierto', 'No se pudo confirmar la recepción del sobre.');

            return;
        }

        $status = (string) $resultado['status'];
        $trackId = trim((string) $resultado['track_id']);
        $estado = $status === '0'
            ? (ctype_digit($trackId) && strlen($trackId) <= 30 && ltrim($trackId, '0') !== '' ? 'enviado' : 'envio_incierto')
            : 'rechazado';
        $this->registrarResultado(
            $dte,
            $envio,
            $estado,
            $estado === 'enviado' ? 'Sobre recibido por el SII.' : "Estado de recepción SII: {$status}.",
            $estado === 'enviado' ? $trackId : null,
            $resultado['response'],
        );
    }

    private function registrarResultado(DteDocumento $dte, DteEnvio $envio, string $estado, string $mensaje, ?string $trackId = null, ?string $respuesta = null): void
    {
        DB::transaction(function () use ($dte, $envio, $estado, $mensaje, $trackId, $respuesta): void {
            $envio->update([
                'estado' => $estado,
                'track_id' => $trackId,
                'respuesta_sii' => $respuesta ?? $mensaje,
                'respuesta_at' => now(),
            ]);
            $dte->update([
                'estado' => $estado,
                'estado_sii' => $mensaje,
                'track_id' => $trackId,
            ]);
        });
    }

    private function mapearDatosFactura(Factura $factura, int $folio): array
    {
        $factura->load(['cliente', 'detalles.producto']);
        $config = ConfiguracionSii::where('owner_id', $factura->owner_id)->firstOrFail();

        return [
            'rut_emisor' => $config->rut,
            'razon_social_emisor' => $config->razon_social,
            'giro_emisor' => $config->giro,
            'direccion_emisor' => $config->direccion,
            'comuna_emisor' => $config->comuna,
            'ciudad_emisor' => $config->ciudad,
            'actividad_economica' => $config->acteco,
            'rut_receptor' => $factura->cliente->rut ?? $factura->cliente->nit,
            'razon_social_receptor' => $factura->cliente->nombre,
            'giro_receptor' => $factura->cliente->giro,
            'direccion_receptor' => $factura->cliente->direccion,
            'comuna_receptor' => $factura->cliente->comuna,
            'ciudad_receptor' => $factura->cliente->ciudad,
            'fecha' => $factura->fecha->format('Y-m-d'),
            'folio' => $folio,
            'items' => $factura->detalles->map(fn ($d) => [
                'nombre' => $d->producto->nombre,
                'cantidad' => (int) $d->cantidad,
                'precio_unitario' => (int) $d->precio_unitario,
            ])->toArray(),
        ];
    }

    private function mapearDatosVenta(Venta $venta, ConfiguracionSii $config): array
    {
        $venta->load(['cliente', 'detalleVentas.producto']);
        $cliente = $venta->cliente;
        if (! $cliente || (int) $cliente->owner_id !== (int) $venta->owner_id
            || $venta->tipo_documento !== 'factura' || in_array($venta->estado, ['anulada', 'cancelada'], true)
            || strtoupper($venta->currency ?? 'CLP') !== 'CLP' || ! $venta->fecha
            || $venta->fecha->toDateString() > now('America/Santiago')->toDateString()) {
            $this->errorVenta('Selecciona una venta de factura vigente en CLP con un receptor de la empresa.');
        }
        if (! $config->certificado_path || ! $config->resolucion_fecha || $config->resolucion_numero === null
            || ! $config->acteco || ! ChileanRut::validate((string) $config->rut)
            || ! ChileanRut::validate((string) ($cliente->rut ?: $cliente->nit))) {
            $this->errorVenta('Completa los RUT, actividad económica, resolución y certificado digital.');
        }

        $datos = [
            'rut_emisor' => str_replace('.', '', ChileanRut::format($config->rut)),
            'rut_receptor' => str_replace('.', '', ChileanRut::format($cliente->rut ?: $cliente->nit)),
            'razon_social_emisor' => $this->texto($config->razon_social, 100),
            'giro_emisor' => $this->texto($config->giro, 80),
            'direccion_emisor' => $this->texto($config->direccion, 70),
            'comuna_emisor' => $this->texto($config->comuna, 20),
            'ciudad_emisor' => $this->texto($config->ciudad, 20),
            'actividad_economica' => $config->acteco,
            'razon_social_receptor' => $this->texto($cliente->nombre, 100),
            'giro_receptor' => $this->texto($cliente->giro, 40),
            'direccion_receptor' => $this->texto($cliente->direccion, 70),
            'comuna_receptor' => $this->texto($cliente->comuna, 20),
            'fecha' => $venta->fecha->toDateString(),
        ];

        $items = $venta->detalleVentas->map(function ($detalle) use ($venta): array {
            if ((int) $detalle->owner_id !== (int) $venta->owner_id || (float) $detalle->cantidad <= 0 || (float) $detalle->precio_unitario < 0) {
                $this->errorVenta('La venta contiene cantidades o precios inválidos.');
            }

            return [
                'nombre' => $this->texto($detalle->producto?->nombre, 80),
                'cantidad' => (float) $detalle->cantidad,
                'precio_unitario' => (float) $detalle->precio_unitario,
            ];
        })->values();
        $descuento = (int) round((float) $venta->monto_descuento);
        $neto = $items->sum(fn (array $item): int => (int) round($item['cantidad'] * $item['precio_unitario'])) - $descuento;
        $iva = (int) round($neto * DteXmlGenerator::IVA);

        if ($items->isEmpty() || $items->count() > 60 || $descuento < 0 || $neto <= 0
            || (float) $iva !== (float) $venta->iva || (float) ($neto + $iva) !== (float) $venta->total) {
            $this->errorVenta('Los detalles, descuentos e IVA de la venta no cuadran para una factura afecta tipo 33.');
        }

        return $datos + ['items' => $items->all(), 'descuento_global' => $descuento, 'monto_neto' => $neto, 'monto_iva' => $iva, 'monto_total' => $neto + $iva];
    }

    private function texto(?string $texto, int $maximo): string
    {
        $texto = trim((string) $texto);
        if ($texto === '' || preg_match('/[^\x{0020}-\x{007E}\x{00A0}-\x{00FF}]/u', $texto) !== 0) {
            $this->errorVenta('El emisor, receptor y los productos deben tener datos completos y compatibles con el formato XML del SII.');
        }

        return mb_substr($texto, 0, $maximo);
    }

    private function errorVenta(string $mensaje): never
    {
        throw ValidationException::withMessages(['venta' => $mensaje]);
    }

    private function construirSobre(string $firmado, ConfiguracionSii $config, string $emisor, string $firmante): string
    {
        $fecha = $config->resolucion_fecha->toDateString();
        $resolucion = $config->resolucion_numero;
        $timestamp = now('America/Santiago')->format('Y-m-d\TH:i:s');
        $dte = new DOMDocument;
        $dte->loadXML($firmado, LIBXML_NONET);

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<EnvioDTE xmlns="http://www.sii.cl/SiiDte" version="1.0"><SetDTE ID="SetDoc"><Caratula version="1.0">'
            ."<RutEmisor>{$emisor}</RutEmisor><RutEnvia>{$firmante}</RutEnvia><RutReceptor>60803000-K</RutReceptor>"
            ."<FchResol>{$fecha}</FchResol><NroResol>{$resolucion}</NroResol><TmstFirmaEnv>{$timestamp}</TmstFirmaEnv>"
            .'<SubTotDTE><TpoDTE>33</TpoDTE><NroDTE>1</NroDTE></SubTotDTE></Caratula>'
            .$dte->saveXML($dte->documentElement).'</SetDTE></EnvioDTE>';
    }
}
