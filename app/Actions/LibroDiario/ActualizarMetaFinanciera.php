<?php

namespace App\Actions\LibroDiario;

use App\Enums\LibroDiario\PrioridadMeta;
use App\Models\MetaFinanciera;
use App\Models\User;

class ActualizarMetaFinanciera
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(User $actor, MetaFinanciera $meta, array $datos): MetaFinanciera
    {
        $registro = MetaFinanciera::query()
            ->where('owner_id', $actor->getOwnerId())
            ->whereKey($meta->getKey())
            ->firstOrFail();

        $permitidos = ['nombre', 'monto_objetivo', 'fecha_limite', 'prioridad', 'categoria'];
        $cambios = array_intersect_key($datos, array_flip($permitidos));

        if (array_key_exists('prioridad', $cambios) && ! $cambios['prioridad'] instanceof PrioridadMeta) {
            $cambios['prioridad'] = PrioridadMeta::from((string) $cambios['prioridad']);
        }

        if (array_key_exists('monto_objetivo', $cambios)) {
            $cambios['monto_objetivo'] = (int) $cambios['monto_objetivo'];
        }

        if (array_key_exists('nombre', $cambios)) {
            $cambios['nombre'] = trim((string) $cambios['nombre']);
        }

        if (array_key_exists('categoria', $cambios)) {
            $texto = trim((string) ($cambios['categoria'] ?? ''));
            $cambios['categoria'] = $texto === '' ? null : $texto;
        }

        $registro->update($cambios);

        return $registro->refresh();
    }
}
