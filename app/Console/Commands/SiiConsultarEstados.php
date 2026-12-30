<?php

namespace App\Console\Commands;

use App\Models\DteEnvio;
use App\Scopes\OwnerScope;
use App\Services\Sii\SiiSoapClient;
use App\Services\SiiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SiiConsultarEstados extends Command
{
    protected $signature = 'sii:consultar-estados {--limit=50 : Máximo de envíos a consultar}';

    protected $description = 'Consulta en el SII el estado de los envíos DTE pendientes usando su TrackID';

    public function handle(SiiSoapClient $soapClient, SiiService $siiService): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $envios = DteEnvio::withoutGlobalScope(OwnerScope::class)
            ->pendiente()
            ->whereNotNull('track_id')
            ->where('track_id', '!=', '')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $actualizados = 0;

        foreach ($envios as $envio) {
            try {
                $ambiente = $envio->ambiente ?: 'certificacion';
                $baseUrl = $ambiente === 'produccion'
                    ? 'https://palena.sii.cl/DTEWS/QueryEstUp.jws'
                    : 'https://maullin.sii.cl/DTEWS/QueryEstUp.jws';

                $token = $siiService->getTokenForOwner((int) $envio->owner_id, $ambiente);
                $resultado = $soapClient->consultarEstadoEnvio(
                    $baseUrl,
                    $token,
                    (string) $envio->rut_emisor,
                    (string) $envio->track_id
                );

                $estado = match (strtoupper($resultado['estado'])) {
                    'EPR', 'DOK' => 'aceptado',
                    'RCH', 'RFR', 'RSC' => 'rechazado',
                    default => $envio->estado,
                };

                $envio->update([
                    'estado' => $estado,
                    'respuesta_sii' => $resultado['xml'],
                    'respuesta_at' => now(),
                ]);

                $actualizados++;
            } catch (Throwable $e) {
                Log::warning('Error al consultar estado de envío SII', [
                    'dte_envio_id' => $envio->id,
                    'track_id' => $envio->track_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Envíos consultados/actualizados: {$actualizados}");

        return self::SUCCESS;
    }
}
