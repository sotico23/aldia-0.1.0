<?php

namespace App\Policies;

use App\Models\AporteMeta;
use App\Models\User;

class AporteMetaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AporteMeta $aporte): bool
    {
        return $this->mismoOwner($user, $aporte->owner_id);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function delete(User $user, AporteMeta $aporte): bool
    {
        return $this->mismoOwner($user, $aporte->owner_id);
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
