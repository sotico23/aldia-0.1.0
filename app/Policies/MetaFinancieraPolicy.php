<?php

namespace App\Policies;

use App\Models\MetaFinanciera;
use App\Models\User;

class MetaFinancieraPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('libro-diario.metas.viewAny');
    }

    public function view(User $user, MetaFinanciera $meta): bool
    {
        return $user->can('libro-diario.metas.view')
            && $this->mismoOwner($user, $meta->owner_id);
    }

    public function create(User $user): bool
    {
        return $user->can('libro-diario.metas.create');
    }

    public function update(User $user, MetaFinanciera $meta): bool
    {
        return $user->can('libro-diario.metas.edit')
            && $this->mismoOwner($user, $meta->owner_id);
    }

    public function delete(User $user, MetaFinanciera $meta): bool
    {
        return $user->can('libro-diario.metas.delete')
            && $this->mismoOwner($user, $meta->owner_id);
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
