<?php

namespace App\Policies;

use App\Models\AporteMeta;
use App\Models\User;

class AporteMetaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('libro-diario.metas.viewAny');
    }

    public function view(User $user, AporteMeta $aporte): bool
    {
        return $user->can('libro-diario.metas.view')
            && $this->mismoOwner($user, $aporte->owner_id);
    }

    public function create(User $user): bool
    {
        return $user->can('libro-diario.aportes.create');
    }

    public function delete(User $user, AporteMeta $aporte): bool
    {
        return $user->can('libro-diario.aportes.delete')
            && $this->mismoOwner($user, $aporte->owner_id);
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
