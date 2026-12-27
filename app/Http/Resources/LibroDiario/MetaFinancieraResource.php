<?php

namespace App\Http\Resources\LibroDiario;

use App\Models\MetaFinanciera;
use App\Services\LibroDiario\CalcularProgresoMeta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MetaFinanciera
 */
class MetaFinancieraResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $progreso = app(CalcularProgresoMeta::class)->calcular($this->resource);

        return [
            'id' => (int) $this->id,
            'nombre' => $this->nombre,
            'monto_objetivo' => (int) $this->monto_objetivo,
            'fecha_limite' => $this->fecha_limite->toDateString(),
            'prioridad' => $this->prioridad->value,
            'prioridad_label' => $this->prioridad->label(),
            'categoria' => $this->categoria,
            'monto_aportado' => $progreso['monto_aportado'],
            'monto_restante' => $progreso['monto_restante'],
            'porcentaje_avance' => $progreso['porcentaje_avance'],
            'porcentaje_real' => $progreso['porcentaje_real'],
            'dias_restantes' => $progreso['dias_restantes'],
            'estado' => $progreso['estado']->value,
            'estado_label' => $progreso['estado_label'],
            'ritmo_sugerido' => $progreso['ritmo_sugerido'],
            'aportes' => AporteMetaResource::collection($this->whenLoaded('aportes')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
