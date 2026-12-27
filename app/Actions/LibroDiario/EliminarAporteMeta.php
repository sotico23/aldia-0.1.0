<?php

namespace App\Actions\LibroDiario;

use App\Models\AporteMeta;
use App\Models\User;

class EliminarAporteMeta
{
    public function ejecutar(User $actor, AporteMeta $aporte): void
    {
        $registro = AporteMeta::query()
            ->where('owner_id', $actor->getOwnerId())
            ->whereKey($aporte->getKey())
            ->firstOrFail();

        $registro->delete();
    }
}
