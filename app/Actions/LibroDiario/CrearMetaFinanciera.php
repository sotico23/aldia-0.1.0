<?php

namespace App\Actions\LibroDiario;

use App\Enums\LibroDiario\PrioridadMeta;
use App\Models\MetaFinanciera;
use App\Models\User;

class CrearMetaFinanciera
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(User $actor, array $datos): MetaFinanciera
    {
        return MetaFinanciera::create([
            'owner_id' => $actor->getOwnerId(),
            'nombre' => trim((string) $datos['nombre']),
            'monto_objetivo' => (int) $datos['monto_objetivo'],
            'fecha_limite' => (string) $datos['fecha_limite'],
            'prioridad' => $datos['prioridad'] instanceof PrioridadMeta
                ? $datos['prioridad']
                : PrioridadMeta::from((string) $datos['prioridad']),
            'categoria' => $this->textoOpcional($datos['categoria'] ?? null),
        ]);
    }

    private function textoOpcional(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
