<?php

namespace App\Actions\LibroDiario;

use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EliminarMetaFinanciera
{
    public function ejecutar(User $actor, MetaFinanciera $meta): void
    {
        $ownerId = $actor->getOwnerId();

        DB::transaction(function () use ($ownerId, $meta): void {
            $registro = MetaFinanciera::query()
                ->where('owner_id', $ownerId)
                ->whereKey($meta->getKey())
                ->firstOrFail();

            AporteMeta::query()
                ->where('owner_id', $ownerId)
                ->where('meta_id', $registro->id)
                ->delete();

            $registro->delete();
        });
    }
}
