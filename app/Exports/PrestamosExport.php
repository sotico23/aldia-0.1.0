<?php

namespace App\Exports;

use App\Models\Prestamo;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PrestamosExport implements FromCollection, WithHeadings, WithMapping
{
    public function collection(): Collection
    {
        return Prestamo::query()
            ->with('empleado:id,nombre,apellido,rut')
            ->where('owner_id', auth()->user()->getOwnerId())
            ->orderByDesc('created_at')
            ->get();
    }

    public function headings(): array
    {
        return [
            'ID', 'Empleado ID', 'RUT Empleado', 'Empleado', 'Tipo', 'Monto Total',
            'Numero Cuotas', 'Frecuencia', 'Fecha Inicio', 'Fecha Fin', 'Estado',
            'Motivo', 'Notas',
        ];
    }

    public function map(Prestamo $prestamo): array
    {
        return [
            $prestamo->id,
            $prestamo->empleado_id,
            $prestamo->empleado?->rut,
            trim(($prestamo->empleado?->nombre ?? '').' '.($prestamo->empleado?->apellido ?? '')),
            $prestamo->tipo,
            $prestamo->monto_total,
            $prestamo->numero_cuotas,
            $prestamo->frecuencia,
            $prestamo->fecha_inicio?->toDateString(),
            $prestamo->fecha_fin?->toDateString(),
            $prestamo->estado,
            $prestamo->motivo,
            $prestamo->notas,
        ];
    }
}
