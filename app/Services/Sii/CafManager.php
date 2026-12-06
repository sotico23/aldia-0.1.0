<?php

namespace App\Services\Sii;

use App\Models\CafFolio;
use App\Models\ConfiguracionSii;
use App\Support\ChileanRut;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SimpleXMLElement;

class CafManager
{
    public function importar(string $xmlCaf, int $ownerId): CafFolio
    {
        $datos = $this->parsearXml($xmlCaf)->CAF->DA;
        $rut = (string) $datos->RE;
        $tipoDoc = filter_var((string) $datos->TD, FILTER_VALIDATE_INT);
        $desde = filter_var((string) $datos->RNG->D, FILTER_VALIDATE_INT);
        $hasta = filter_var((string) $datos->RNG->H, FILTER_VALIDATE_INT);
        $fecha = (string) $datos->FA;

        if ($tipoDoc === false || $tipoDoc < 1 || $tipoDoc > 999
            || $desde === false || $desde < 1 || $hasta === false || $hasta < $desde
            || $hasta > 4294967294 || ! ChileanRut::validate($rut)) {
            throw ValidationException::withMessages(['archivo_caf' => 'El CAF debe contener un RUT, tipo de documento y rango de folios válidos.']);
        }

        $fechaAutorizacion = CarbonImmutable::canBeCreatedFromFormat($fecha, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha)
            : null;

        if (! $fechaAutorizacion || $fechaAutorizacion->toDateString() !== $fecha) {
            throw ValidationException::withMessages(['archivo_caf' => 'El CAF debe indicar una fecha de autorización válida.']);
        }

        $vencimiento = $fechaAutorizacion->addMonthsNoOverflow(6)->toDateString();

        if ($fechaAutorizacion->isFuture() || $vencimiento < now()->toDateString()) {
            throw ValidationException::withMessages(['archivo_caf' => 'La fecha de autorización del CAF está fuera de vigencia.']);
        }

        return DB::transaction(function () use ($xmlCaf, $ownerId, $rut, $tipoDoc, $desde, $hasta, $vencimiento): CafFolio {
            $config = ConfiguracionSii::where('owner_id', $ownerId)->lockForUpdate()->first();

            if (! $config?->rut || ChileanRut::format($config->rut) !== ChileanRut::format($rut)) {
                throw ValidationException::withMessages(['archivo_caf' => 'Configura los datos del emisor con el mismo RUT que figura en el CAF.']);
            }

            $ambiente = $config->ambiente ?? 'certificacion';
            $seSuperpone = CafFolio::where('owner_id', $ownerId)
                ->where('tipo_documento', $tipoDoc)
                ->where('ambiente', $ambiente)
                ->where('folio_desde', '<=', $hasta)
                ->where('folio_hasta', '>=', $desde)
                ->exists();

            if ($seSuperpone) {
                throw ValidationException::withMessages(['archivo_caf' => 'El rango se superpone con un CAF registrado para este tipo de documento y ambiente.']);
            }

            return CafFolio::create([
                'owner_id' => $ownerId,
                'tipo_documento' => $tipoDoc,
                'folio_desde' => $desde,
                'folio_hasta' => $hasta,
                'folio_siguiente' => $desde,
                'xml_caf' => $xmlCaf,
                'fecha_vencimiento' => $vencimiento,
                'ambiente' => $ambiente,
                'agotado' => false,
            ]);
        });
    }

    /** @return array{folio: int, caf: CafFolio} */
    public function obtenerSiguienteFolio(int $tipoDocumento, int $ownerId, string $ambiente): array
    {
        return DB::transaction(function () use ($tipoDocumento, $ownerId, $ambiente): array {
            $caf = CafFolio::where('owner_id', $ownerId)
                ->where('tipo_documento', $tipoDocumento)
                ->where('ambiente', $ambiente)
                ->vigente()
                ->whereColumn('folio_siguiente', '<=', 'folio_hasta')
                ->orderBy('folio_siguiente')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            $folio = $caf?->reservarFolio();

            if ($folio === null) {
                throw new RuntimeException("No hay CAF vigente disponible para tipo {$tipoDocumento} en {$ambiente}.");
            }

            return ['folio' => $folio, 'caf' => $caf];
        });
    }

    private function parsearXml(string $xmlCaf): SimpleXMLElement
    {
        $usarErroresInternos = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($xmlCaf, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($usarErroresInternos);
        }

        if ($xml === false || $xml->getName() !== 'AUTORIZACION' || ! isset($xml->CAF->DA->RNG)) {
            throw ValidationException::withMessages(['archivo_caf' => 'El archivo no contiene un XML de autorización CAF válido.']);
        }

        return $xml;
    }

    /** @return Collection<int, CafFolio> */
    public function listarPorOwner(int $ownerId, string $ambiente): Collection
    {
        return CafFolio::where('owner_id', $ownerId)
            ->where('ambiente', $ambiente)
            ->orderBy('tipo_documento')
            ->orderBy('folio_desde')
            ->get();
    }
}
