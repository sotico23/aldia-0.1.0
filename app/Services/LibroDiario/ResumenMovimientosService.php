<?php

namespace App\Services\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\MovimientoFinanciero;
use Illuminate\Database\Eloquent\Builder;

class ResumenMovimientosService
{
    /**
     * Construye la consulta de movimientos del tenant aplicando los filtros
     * compartidos por Livewire, API y exportaciones.
     *
     * @param  array<string, mixed>  $filtros
     * @return Builder<MovimientoFinanciero>
     */
    public function query(int $ownerId, array $filtros = [], bool $soloConfirmados = false): Builder
    {
        $query = MovimientoFinanciero::query()->where('owner_id', $ownerId);

        if ($soloConfirmados) {
            $query->where('estado', EstadoMovimiento::Confirmado->value);
        }

        $desde = $this->texto($filtros['desde'] ?? null);
        $hasta = $this->texto($filtros['hasta'] ?? null);
        $tipo = $this->texto($filtros['tipo'] ?? null);
        $estado = $this->texto($filtros['estado'] ?? null);
        $categoria = $this->texto($filtros['categoria'] ?? null);
        $metodoPago = $this->texto($filtros['metodo_pago'] ?? null);
        $busqueda = $this->texto($filtros['search'] ?? null);

        if ($desde !== null) {
            $query->whereDate('fecha', '>=', $desde);
        }

        if ($hasta !== null) {
            $query->whereDate('fecha', '<=', $hasta);
        }

        if ($tipo !== null) {
            $query->where('tipo', $tipo);
        }

        if (! $soloConfirmados && $estado !== null) {
            $query->where('estado', $estado);
        }

        if ($categoria !== null) {
            $query->where('categoria', $categoria);
        }

        if ($metodoPago !== null) {
            $query->where('metodo_pago', $metodoPago);
        }

        if ($busqueda !== null) {
            $query->where(function (Builder $query) use ($busqueda): void {
                $query->where('categoria', 'like', "%{$busqueda}%")
                    ->orWhere('referencia', 'like', "%{$busqueda}%")
                    ->orWhere('nota', 'like', "%{$busqueda}%")
                    ->orWhere('metodo_pago', 'like', "%{$busqueda}%");
            });
        }

        return $query;
    }

    /**
     * Totales del conjunto filtrado. Siempre considera solo movimientos
     * confirmados, aunque el listado esté filtrando por otro estado.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{
     *     ingresos: int,
     *     egresos: int,
     *     gastos: int,
     *     pagos: int,
     *     salidas_totales: int,
     *     saldo_neto: int,
     *     cantidad: int
     * }
     */
    public function resumen(int $ownerId, array $filtros = []): array
    {
        unset($filtros['estado']);

        $fila = $this->query($ownerId, $filtros, true)
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE 0 END), 0) as ingresos")
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'egreso' THEN monto ELSE 0 END), 0) as egresos")
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'gasto' THEN monto ELSE 0 END), 0) as gastos")
            ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'pago' THEN monto ELSE 0 END), 0) as pagos")
            ->selectRaw('COUNT(*) as cantidad')
            ->toBase()
            ->first();

        $ingresos = (int) ($fila->ingresos ?? 0);
        $egresos = (int) ($fila->egresos ?? 0);
        $gastos = (int) ($fila->gastos ?? 0);
        $pagos = (int) ($fila->pagos ?? 0);
        $salidas = $egresos + $gastos + $pagos;

        return [
            'ingresos' => $ingresos,
            'egresos' => $egresos,
            'gastos' => $gastos,
            'pagos' => $pagos,
            'salidas_totales' => $salidas,
            'saldo_neto' => $ingresos - $salidas,
            'cantidad' => (int) ($fila->cantidad ?? 0),
        ];
    }

    /**
     * Categorías distintas registradas por el tenant para selects de filtro.
     *
     * @return list<string>
     */
    public function categorias(int $ownerId): array
    {
        return MovimientoFinanciero::query()
            ->where('owner_id', $ownerId)
            ->whereNotNull('categoria')
            ->distinct()
            ->orderBy('categoria')
            ->pluck('categoria')
            ->filter(fn (mixed $valor): bool => trim((string) $valor) !== '')
            ->map(fn (mixed $valor): string => (string) $valor)
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function tipos(): array
    {
        return array_map(
            fn (TipoMovimiento $tipo): array => ['value' => $tipo->value, 'label' => $tipo->label()],
            TipoMovimiento::cases(),
        );
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
