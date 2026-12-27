<?php

namespace App\Http\Resources\LibroDiario;

use App\Models\AporteMeta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AporteMeta
 */
class AporteMetaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'meta_id' => (int) $this->meta_id,
            'movimiento_id' => $this->movimiento_id !== null ? (int) $this->movimiento_id : null,
            'monto' => (int) $this->monto,
            'fecha' => $this->fecha->toDateString(),
            'nota' => $this->nota,
            'movimiento' => $this->when(
                $this->resource->relationLoaded('movimiento'),
                fn (): ?MovimientoFinancieroResource => $this->movimiento
                    ? new MovimientoFinancieroResource($this->movimiento)
                    : null,
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
