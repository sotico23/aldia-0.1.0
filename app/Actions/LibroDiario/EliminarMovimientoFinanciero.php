<?php

namespace App\Actions\LibroDiario;

use App\Models\AporteMeta;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EliminarMovimientoFinanciero
{
    public function ejecutar(User $actor, MovimientoFinanciero $movimiento): void
    {
        $ownerId = $actor->getOwnerId();

        DB::transaction(function () use ($ownerId, $movimiento): void {
            $registro = MovimientoFinanciero::query()
                ->where('owner_id', $ownerId)
                ->whereKey($movimiento->getKey())
                ->firstOrFail();

            AporteMeta::query()
                ->where('owner_id', $ownerId)
                ->where('movimiento_id', $registro->id)
                ->update(['movimiento_id' => null]);

            $registro->delete();
        });
    }
}
