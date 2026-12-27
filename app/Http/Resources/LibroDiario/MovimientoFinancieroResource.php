<?php

namespace App\Http\Resources\LibroDiario;

use App\Models\MovimientoFinanciero;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MovimientoFinanciero
 */
class MovimientoFinancieroResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'tipo' => $this->tipo->value,
            'tipo_label' => $this->tipo->label(),
            'monto' => (int) $this->monto,
            'fecha' => $this->fecha->toDateString(),
            'categoria' => $this->categoria,
            'metodo_pago' => $this->metodo_pago,
            'referencia' => $this->referencia,
            'nota' => $this->nota,
            'estado' => $this->estado->value,
            'estado_label' => $this->estado->label(),
            'aporte_id' => $this->when(
                $this->resource->relationLoaded('aporte'),
                fn (): ?int => $this->aporte?->id,
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
