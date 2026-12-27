<?php

namespace App\Exports\LibroDiario;

use App\Models\MovimientoFinanciero;
use App\Services\LibroDiario\ResumenMovimientosService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class MovimientosFinancierosExport implements FromCollection, WithHeadings, WithMapping
{
    /**
     * @param  array<string, mixed>  $filtros
     */
    public function __construct(protected array $filtros = []) {}

    /**
     * @return Collection<int, MovimientoFinanciero>
     */
    public function collection(): Collection
    {
        $ownerId = (int) auth()->user()->getOwnerId();

        return app(ResumenMovimientosService::class)
            ->query($ownerId, $this->filtros)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Fecha',
            'Tipo',
            'Categoría',
            'Monto (CLP)',
            'Método de pago',
            'Referencia',
            'Estado',
            'Nota',
        ];
    }

    /**
     * @param  MovimientoFinanciero  $movimiento
     * @return list<mixed>
     */
    public function map($movimiento): array
    {
        return [
            $movimiento->fecha->format('Y-m-d'),
            $movimiento->tipo->label(),
            $movimiento->categoria,
            (int) $movimiento->monto,
            $movimiento->metodo_pago,
            $movimiento->referencia,
            $movimiento->estado->label(),
            $movimiento->nota,
        ];
    }
}
