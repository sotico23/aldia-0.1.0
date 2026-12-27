<?php

namespace App\Http\Resources\LibroDiario;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConsejoAdministracionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;

        return [
            'clave' => $data['clave'],
            'tipo' => $data['tipo'],
            'prioridad' => $data['prioridad'],
            'titulo' => $data['titulo'],
            'mensaje' => $data['mensaje'],
            'accion_sugerida' => $data['accion_sugerida'],
            'meta_id' => $data['meta_id'] ?? null,
            'categoria' => $data['categoria'] ?? null,
            'datos' => $data['datos'] ?? [],
        ];
    }
}
