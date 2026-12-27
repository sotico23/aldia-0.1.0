<?php

namespace App\Services\LibroDiario;

use App\Enums\LibroDiario\EstadoMeta;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Models\MetaFinanciera;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class CalcularProgresoMeta
{
    /**
     * @return array{
     *     meta_id: int,
     *     monto_objetivo: int,
     *     monto_aportado: int,
     *     monto_restante: int,
     *     porcentaje_avance: float,
     *     porcentaje_real: float,
     *     dias_restantes: int,
     *     estado: EstadoMeta,
     *     estado_label: string,
     *     ritmo_sugerido: array{diario: int, semanal: int, mensual: int}|null
     * }
     */
    public function calcular(MetaFinanciera $meta, ?CarbonInterface $hoy = null): array
    {
        $fechaReferencia = $this->fechaReferencia($hoy);
        $aportado = (int) ($meta->relationLoaded('aportes')
            ? $meta->aportes->sum('monto')
            : $meta->aportes()->sum('monto'));
        $objetivo = (int) $meta->monto_objetivo;
        $restante = max(0, $objetivo - $aportado);
        $porcentajeReal = $objetivo > 0 ? round(($aportado / $objetivo) * 100, 2) : 0.0;

        $limite = CarbonImmutable::instance($meta->fecha_limite)->startOfDay();
        $diasRestantes = $limite->greaterThanOrEqualTo($fechaReferencia)
            ? (int) round($fechaReferencia->diffInDays($limite, true))
            : -(int) round($limite->diffInDays($fechaReferencia, true));

        if ($restante === 0) {
            $estado = EstadoMeta::Completada;
        } elseif ($diasRestantes < 0) {
            $estado = EstadoMeta::Vencida;
        } else {
            $estado = EstadoMeta::EnCurso;
        }

        if ($estado === EstadoMeta::Completada) {
            $ritmo = ['diario' => 0, 'semanal' => 0, 'mensual' => 0];
        } elseif ($estado === EstadoMeta::Vencida) {
            $ritmo = null;
        } else {
            $diasEfectivos = max(1, $diasRestantes);
            $ritmo = [
                'diario' => (int) ceil($restante / $diasEfectivos),
                'semanal' => (int) ceil(($restante * 7) / $diasEfectivos),
                'mensual' => (int) ceil(($restante * 30) / $diasEfectivos),
            ];
        }

        return [
            'meta_id' => (int) $meta->id,
            'monto_objetivo' => $objetivo,
            'monto_aportado' => $aportado,
            'monto_restante' => $restante,
            'porcentaje_avance' => min(100.0, $porcentajeReal),
            'porcentaje_real' => $porcentajeReal,
            'dias_restantes' => $diasRestantes,
            'estado' => $estado,
            'estado_label' => $estado->label(),
            'ritmo_sugerido' => $ritmo,
        ];
    }

    /**
     * @param  Collection<int, MetaFinanciera>  $metas
     * @return array{
     *     total_metas: int,
     *     completadas: int,
     *     en_curso: int,
     *     vencidas: int,
     *     monto_objetivo_total: int,
     *     monto_aportado_total: int,
     *     monto_restante_total: int,
     *     porcentaje_avance: float
     * }
     */
    public function resumenGlobal(Collection $metas, ?CarbonInterface $hoy = null): array
    {
        $objetivoTotal = 0;
        $aportadoTotal = 0;
        $completadas = 0;
        $enCurso = 0;
        $vencidas = 0;

        foreach ($metas as $meta) {
            $progreso = $this->calcular($meta, $hoy);
            $objetivoTotal += $progreso['monto_objetivo'];
            $aportadoTotal += $progreso['monto_aportado'];

            match ($progreso['estado']) {
                EstadoMeta::Completada => $completadas++,
                EstadoMeta::EnCurso => $enCurso++,
                EstadoMeta::Vencida => $vencidas++,
            };
        }

        return [
            'total_metas' => $metas->count(),
            'completadas' => $completadas,
            'en_curso' => $enCurso,
            'vencidas' => $vencidas,
            'monto_objetivo_total' => $objetivoTotal,
            'monto_aportado_total' => $aportadoTotal,
            'monto_restante_total' => max(0, $objetivoTotal - $aportadoTotal),
            'porcentaje_avance' => $objetivoTotal > 0
                ? min(100.0, round(($aportadoTotal / $objetivoTotal) * 100, 2))
                : 0.0,
        ];
    }

    /**
     * Lista metas del tenant con filtros derivados (estado) y paginación.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listar(int $ownerId, array $filtros = [], int $porPagina = 15, ?int $pagina = null, ?CarbonInterface $hoy = null): LengthAwarePaginator
    {
        $busqueda = trim((string) ($filtros['search'] ?? ''));
        $prioridad = (string) ($filtros['prioridad'] ?? '');
        $estadoFiltro = (string) ($filtros['estado'] ?? '');

        $query = MetaFinanciera::query()
            ->where('owner_id', $ownerId)
            ->with('aportes');

        if ($busqueda !== '') {
            $query->where(function ($query) use ($busqueda): void {
                $query->where('nombre', 'like', "%{$busqueda}%")
                    ->orWhere('categoria', 'like', "%{$busqueda}%");
            });
        }

        if ($prioridad !== '') {
            $query->where('prioridad', $prioridad);
        }

        $metas = $query->get()
            ->map(fn (MetaFinanciera $meta): array => [
                'meta' => $meta,
                'progreso' => $this->calcular($meta, $hoy),
            ])
            ->when($estadoFiltro !== '', fn (Collection $items): Collection => $items
                ->filter(fn (array $item): bool => $item['progreso']['estado']->value === $estadoFiltro))
            ->sort(function (array $a, array $b): int {
                $porPrioridad = $this->pesoPrioridad($b['meta']->prioridad) <=> $this->pesoPrioridad($a['meta']->prioridad);

                if ($porPrioridad !== 0) {
                    return $porPrioridad;
                }

                return $a['meta']->fecha_limite->timestamp <=> $b['meta']->fecha_limite->timestamp
                    ?: $a['meta']->id <=> $b['meta']->id;
            })
            ->values();

        $total = $metas->count();
        $pagina = max(1, $pagina ?? Paginator::resolveCurrentPage());
        $items = $metas->forPage($pagina, $porPagina)->values();

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $items,
            $total,
            $porPagina,
            $pagina,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ],
        );
    }

    private function pesoPrioridad(PrioridadMeta|string|null $prioridad): int
    {
        if ($prioridad instanceof PrioridadMeta) {
            return $prioridad->weight();
        }

        return PrioridadMeta::tryFrom((string) $prioridad)?->weight() ?? 0;
    }

    private function fechaReferencia(?CarbonInterface $hoy): CarbonImmutable
    {
        return $hoy !== null
            ? CarbonImmutable::instance($hoy)->startOfDay()
            : CarbonImmutable::now()->startOfDay();
    }
}
