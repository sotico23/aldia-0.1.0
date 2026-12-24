<?php

namespace App\Exports;

use App\Models\PrestamoCuota;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class CuotasPendientesExport implements FromCollection, WithHeadings, WithMapping
{
    public function collection(): Collection
    {
        return PrestamoCuota::query()
            ->with(['prestamo:id,empleado_id,tipo', 'prestamo.empleado:id,nombre,apellido,rut'])
            ->where('owner_id', auth()->user()->getOwnerId())
            ->where('estado', 'pendiente')
            ->where('fecha_vencimiento', '<=', now()->endOfMonth())
            ->orderBy('fecha_vencimiento')
            ->get();
    }

    public function headings(): array
    {
        return [
            'Cuota ID', 'Prestamo ID', 'Empleado ID', 'RUT Empleado', 'Empleado', 'Tipo',
            'Numero Cuota', 'Monto', 'Fecha Vencimiento', 'Estado', 'Fecha Pago',
            'Monto Pagado', 'Metodo Pago', 'Referencia Pago', 'Notas',
        ];
    }

    public function map(PrestamoCuota $cuota): array
    {
        $empleado = $cuota->prestamo?->empleado;

        return [
            $cuota->id,
            $cuota->prestamo_id,
            $cuota->prestamo?->empleado_id,
            $empleado?->rut,
            trim(($empleado?->nombre ?? '').' '.($empleado?->apellido ?? '')),
            $cuota->prestamo?->tipo,
            $cuota->numero_cuota,
            $cuota->monto,
            $cuota->fecha_vencimiento?->toDateString(),
            $cuota->estado,
            null,
            $cuota->monto,
            null,
            null,
            null,
        ];
    }
}
