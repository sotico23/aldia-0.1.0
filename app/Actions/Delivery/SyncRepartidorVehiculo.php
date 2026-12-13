<?php

namespace App\Actions\Delivery;

use App\Models\Repartidor;
use App\Models\Vehiculo;

/**
 * Sincroniza el vehículo asignado a un repartidor de empresa.
 *
 * Reglas:
 *  - Si el repartidor usará vehículo personal, se libera cualquier vehículo
 *    de flota y se guarda `usa_vehiculo_personal = true`.
 *  - Si se asigna un vehículo de flota, se valida que pertenezca al tenant y
 *    que esté disponible, se marca como `en_ruta` y se guarda la relación.
 *  - Al cambiar o quitar el vehículo, el anterior vuelve a `disponible`.
 */
class SyncRepartidorVehiculo
{
    public function handle(Repartidor $repartidor, ?int $vehiculoId, bool $usaVehiculoPersonal, int $ownerId): void
    {
        $anteriorId = $repartidor->vehiculo_id ? (int) $repartidor->vehiculo_id : null;
        $nuevoId = $usaVehiculoPersonal ? null : $vehiculoId;

        if ($nuevoId !== null) {
            $vehiculo = Vehiculo::query()
                ->where('owner_id', $ownerId)
                ->where('id', $nuevoId)
                ->first();

            abort_if($vehiculo === null, 422, 'El vehículo seleccionado no pertenece a tu empresa.');

            if ($nuevoId !== $anteriorId) {
                abort_unless(
                    $vehiculo->estado === 'disponible',
                    422,
                    'El vehículo seleccionado no está disponible.'
                );
            }
        }

        if ($anteriorId !== null && $anteriorId !== $nuevoId) {
            Vehiculo::query()
                ->where('owner_id', $ownerId)
                ->where('id', $anteriorId)
                ->update(['estado' => 'disponible']);
        }

        if ($nuevoId !== null && $nuevoId !== $anteriorId) {
            Vehiculo::query()
                ->where('owner_id', $ownerId)
                ->where('id', $nuevoId)
                ->update(['estado' => 'en_ruta']);
        }

        $repartidor->vehiculo_id = $nuevoId;
        $repartidor->usa_vehiculo_personal = $usaVehiculoPersonal;
        $repartidor->save();
    }
}
