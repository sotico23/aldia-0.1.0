<?php

namespace App\Exports;

use App\Models\Bom;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class BomsExport implements FromCollection, WithHeadings, WithMapping
{
    /** @param array<string, mixed> $filters */
    public function __construct(protected array $filters = []) {}

    /** @return Collection */
    public function collection()
    {
        $ownerId = auth()->user()->getOwnerId();
        $query = Bom::where('owner_id', $ownerId);

        if (! empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('producto_final', 'like', "%{$search}%");
            });
        }

        if (! empty($this->filters['tipo'])) {
            $query->where('tipo', $this->filters['tipo']);
        }

        if (isset($this->filters['activo']) && $this->filters['activo'] !== '') {
            $query->where('activo', in_array($this->filters['activo'], [true, 1, '1'], true));
        }

        return $query->orderBy('nombre')->get();
    }

    public function headings(): array
    {
        return [
            'ID',
            'Nombre',
            'Tipo',
            'Producto Final',
            'Cantidad',
            'Activo',
            'Notas',
            'Materiales',
        ];
    }

    public function map($bom): array
    {
        return [
            $bom->id,
            $bom->nombre,
            $bom->tipo ?: 'bom',
            $bom->producto_final,
            $bom->cantidad,
            $bom->activo ? '1' : '0',
            $bom->notas,
            json_encode($bom->materiales ?? [], JSON_UNESCAPED_UNICODE),
        ];
    }
}
