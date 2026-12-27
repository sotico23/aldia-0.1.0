<?php

namespace App\Http\Controllers\Api\LibroDiario;

use App\Http\Controllers\Controller;
use App\Http\Requests\LibroDiario\GraficosRequest;
use App\Http\Resources\LibroDiario\ReporteGraficosResource;
use App\Services\LibroDiario\ReporteLibroDiarioService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class GraficoController extends Controller
{
    public function __invoke(GraficosRequest $request, ReporteLibroDiarioService $reportes): ReporteGraficosResource
    {
        $validated = $request->validated();
        $hoy = CarbonImmutable::now()->startOfDay();
        $hasta = isset($validated['hasta'])
            ? CarbonImmutable::parse((string) $validated['hasta'])->startOfDay()
            : $hoy;
        $desde = isset($validated['desde'])
            ? CarbonImmutable::parse((string) $validated['desde'])->startOfDay()
            : $hasta->subDays(29);

        if ((int) round($desde->diffInDays($hasta, true)) > 366) {
            throw ValidationException::withMessages([
                'desde' => 'El rango máximo de análisis es de 366 días.',
            ]);
        }

        $reporte = $reportes->reporteCompleto(
            (int) $request->user()->getOwnerId(),
            $desde,
            $hasta,
            (string) ($validated['agrupacion'] ?? 'dia'),
            $hoy,
        );

        return (new ReporteGraficosResource($reporte))->additional(['status' => 'ok']);
    }
}
