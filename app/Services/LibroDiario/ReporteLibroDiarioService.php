<?php

namespace App\Services\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class ReporteLibroDiarioService
{
    public function __construct(
        private readonly ResumenMovimientosService $resumenMovimientos,
        private readonly CalcularProgresoMeta $progresoMeta,
    ) {}

    /**
     * @return array{
     *     desde: string,
     *     hasta: string,
     *     agrupacion: string,
     *     resumen: array<string, int>,
     *     flujo_caja: array<string, mixed>,
     *     categorias: array<string, mixed>,
     *     metas: array<string, mixed>
     * }
     */
    public function reporteCompleto(
        int $ownerId,
        CarbonInterface $desde,
        CarbonInterface $hasta,
        string $agrupacion = 'dia',
        ?CarbonInterface $hoy = null,
    ): array {
        $inicio = CarbonImmutable::instance($desde)->startOfDay();
        $fin = CarbonImmutable::instance($hasta)->startOfDay();

        return [
            'desde' => $inicio->toDateString(),
            'hasta' => $fin->toDateString(),
            'agrupacion' => $agrupacion,
            'resumen' => $this->resumenMovimientos->resumen($ownerId, [
                'desde' => $inicio->toDateString(),
                'hasta' => $fin->toDateString(),
            ]),
            'flujo_caja' => $this->flujoCaja($ownerId, $inicio, $fin, $agrupacion),
            'categorias' => $this->desgloseCategorias($ownerId, $inicio, $fin),
            'metas' => $this->progresoMetas($ownerId, $hoy),
        ];
    }

    /**
     * Serie de flujo de caja agrupada por día, semana o mes. Incluye todos
     * los períodos del rango, incluso aquellos sin movimientos (en cero).
     *
     * @return array{
     *     desde: string,
     *     hasta: string,
     *     agrupacion: string,
     *     items: list<array<string, mixed>>,
     *     maximo: int
     * }
     */
    public function flujoCaja(int $ownerId, CarbonInterface $desde, CarbonInterface $hasta, string $agrupacion = 'dia'): array
    {
        $inicio = CarbonImmutable::instance($desde)->startOfDay();
        $fin = CarbonImmutable::instance($hasta)->startOfDay();
        $agrupacion = in_array($agrupacion, ['dia', 'semana', 'mes'], true) ? $agrupacion : 'dia';

        $buckets = $this->construirBuckets($inicio, $fin, $agrupacion);

        $movimientos = MovimientoFinanciero::query()
            ->where('owner_id', $ownerId)
            ->where('estado', EstadoMovimiento::Confirmado->value)
            ->whereDate('fecha', '>=', $inicio->toDateString())
            ->whereDate('fecha', '<=', $fin->toDateString())
            ->get(['id', 'tipo', 'monto', 'fecha']);

        foreach ($movimientos as $movimiento) {
            $fecha = CarbonImmutable::instance($movimiento->fecha)->startOfDay();
            $clave = $this->claveBucket($fecha, $agrupacion);

            if (! isset($buckets[$clave])) {
                continue;
            }

            $campo = match ($movimiento->tipo) {
                TipoMovimiento::Ingreso => 'ingresos',
                TipoMovimiento::Egreso => 'egresos',
                TipoMovimiento::Gasto => 'gastos',
                TipoMovimiento::Pago => 'pagos',
            };

            $buckets[$clave][$campo] += (int) $movimiento->monto;
        }

        $items = [];
        $maximo = 0;

        foreach ($buckets as $bucket) {
            $salidas = $bucket['egresos'] + $bucket['gastos'] + $bucket['pagos'];
            $neto = $bucket['ingresos'] - $salidas;
            $maximo = max($maximo, $bucket['ingresos'], $salidas);

            $items[] = [
                'clave' => $bucket['clave'],
                'etiqueta' => $bucket['etiqueta'],
                'inicio' => $bucket['inicio'],
                'fin' => $bucket['fin'],
                'ingresos' => $bucket['ingresos'],
                'egresos' => $bucket['egresos'],
                'gastos' => $bucket['gastos'],
                'pagos' => $bucket['pagos'],
                'salidas' => $salidas,
                'neto' => $neto,
            ];
        }

        return [
            'desde' => $inicio->toDateString(),
            'hasta' => $fin->toDateString(),
            'agrupacion' => $agrupacion,
            'items' => $items,
            'maximo' => $maximo,
        ];
    }

    /**
     * Desglose de salidas (egresos, gastos y pagos) confirmadas por categoría.
     *
     * @return array{
     *     total: int,
     *     cantidad: int,
     *     items: list<array{categoria: string, monto: int, cantidad: int, porcentaje: float}>
     * }
     */
    public function desgloseCategorias(int $ownerId, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $inicio = CarbonImmutable::instance($desde)->startOfDay();
        $fin = CarbonImmutable::instance($hasta)->startOfDay();

        $filas = MovimientoFinanciero::query()
            ->where('owner_id', $ownerId)
            ->where('estado', EstadoMovimiento::Confirmado->value)
            ->whereIn('tipo', [
                TipoMovimiento::Egreso->value,
                TipoMovimiento::Gasto->value,
                TipoMovimiento::Pago->value,
            ])
            ->whereDate('fecha', '>=', $inicio->toDateString())
            ->whereDate('fecha', '<=', $fin->toDateString())
            ->selectRaw('categoria, COUNT(*) as cantidad, SUM(monto) as monto')
            ->groupBy('categoria')
            ->orderByDesc('monto')
            ->toBase()
            ->get();

        $total = (int) $filas->sum(fn (object $fila): int => (int) $fila->monto);
        $cantidad = (int) $filas->sum(fn (object $fila): int => (int) $fila->cantidad);

        $items = $filas->map(fn (object $fila): array => [
            'categoria' => (string) $fila->categoria,
            'monto' => (int) $fila->monto,
            'cantidad' => (int) $fila->cantidad,
            'porcentaje' => $total > 0 ? round(((int) $fila->monto / $total) * 100, 1) : 0.0,
        ])->values()->all();

        return [
            'total' => $total,
            'cantidad' => $cantidad,
            'items' => $items,
        ];
    }

    /**
     * Progreso actual de todas las metas del tenant.
     *
     * @return array{resumen: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function progresoMetas(int $ownerId, ?CarbonInterface $hoy = null): array
    {
        $metas = MetaFinanciera::query()
            ->where('owner_id', $ownerId)
            ->with('aportes')
            ->orderBy('fecha_limite')
            ->orderBy('id')
            ->get();

        $items = $metas->map(function (MetaFinanciera $meta) use ($hoy): array {
            $progreso = $this->progresoMeta->calcular($meta, $hoy);

            return [
                'meta_id' => (int) $meta->id,
                'nombre' => $meta->nombre,
                'categoria' => $meta->categoria,
                'prioridad' => $meta->prioridad->value,
                'prioridad_label' => $meta->prioridad->label(),
                'fecha_limite' => $meta->fecha_limite->toDateString(),
                'monto_objetivo' => $progreso['monto_objetivo'],
                'monto_aportado' => $progreso['monto_aportado'],
                'monto_restante' => $progreso['monto_restante'],
                'porcentaje_avance' => $progreso['porcentaje_avance'],
                'porcentaje_real' => $progreso['porcentaje_real'],
                'dias_restantes' => $progreso['dias_restantes'],
                'estado' => $progreso['estado']->value,
                'estado_label' => $progreso['estado_label'],
                'ritmo_sugerido' => $progreso['ritmo_sugerido'],
            ];
        })->values()->all();

        return [
            'resumen' => $this->progresoMeta->resumenGlobal($metas, $hoy),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, array{clave: string, etiqueta: string, inicio: string, fin: string, ingresos: int, egresos: int, gastos: int, pagos: int}>
     */
    private function construirBuckets(CarbonImmutable $inicio, CarbonImmutable $fin, string $agrupacion): array
    {
        $buckets = [];

        if ($agrupacion === 'dia') {
            for ($cursor = $inicio; $cursor->lte($fin); $cursor = $cursor->addDay()) {
                $clave = $cursor->format('Y-m-d');
                $buckets[$clave] = $this->bucket($clave, $cursor->format('d/m'), $clave, $clave);
            }

            return $buckets;
        }

        if ($agrupacion === 'semana') {
            $cursor = $inicio->startOfWeek(CarbonInterface::MONDAY);

            while ($cursor->lte($fin)) {
                $finSemana = $cursor->addDays(6);
                $clave = $cursor->format('Y-m-d');
                $buckets[$clave] = $this->bucket(
                    $clave,
                    'Semana del '.$cursor->format('d/m'),
                    $clave,
                    $finSemana->format('Y-m-d'),
                );
                $cursor = $cursor->addWeek();
            }

            return $buckets;
        }

        $cursor = $inicio->startOfMonth();

        while ($cursor->lte($fin)) {
            $clave = $cursor->format('Y-m');
            $finMes = $cursor->endOfMonth();
            $buckets[$clave] = $this->bucket(
                $clave,
                ucfirst($cursor->locale('es')->translatedFormat('M Y')),
                $cursor->format('Y-m-d'),
                $finMes->format('Y-m-d'),
            );
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $buckets;
    }

    /**
     * @return array{clave: string, etiqueta: string, inicio: string, fin: string, ingresos: int, egresos: int, gastos: int, pagos: int}
     */
    private function bucket(string $clave, string $etiqueta, string $inicio, string $fin): array
    {
        return [
            'clave' => $clave,
            'etiqueta' => $etiqueta,
            'inicio' => $inicio,
            'fin' => $fin,
            'ingresos' => 0,
            'egresos' => 0,
            'gastos' => 0,
            'pagos' => 0,
        ];
    }

    private function claveBucket(CarbonImmutable $fecha, string $agrupacion): string
    {
        return match ($agrupacion) {
            'semana' => $fecha->startOfWeek(CarbonInterface::MONDAY)->format('Y-m-d'),
            'mes' => $fecha->format('Y-m'),
            default => $fecha->format('Y-m-d'),
        };
    }
}
