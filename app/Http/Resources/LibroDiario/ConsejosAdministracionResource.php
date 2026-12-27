<?php

namespace App\Http\Resources\LibroDiario;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConsejosAdministracionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;

        $consejos = array_map(
            fn (array $consejo): array => (new ConsejoAdministracionResource($consejo))->resolve($request),
            $data['consejos'] ?? [],
        );

        return [
            'periodo' => $data['periodo'],
            'comparacion' => $data['comparacion'],
            'resumen' => $data['resumen'],
            'resumen_anterior' => $data['resumen_anterior'],
            'consejos' => $consejos,
        ];
    }
}
