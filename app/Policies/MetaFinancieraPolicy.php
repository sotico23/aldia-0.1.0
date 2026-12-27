<?php

namespace App\Policies;

use App\Models\MetaFinanciera;
use App\Models\User;

class MetaFinancieraPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MetaFinanciera $meta): bool
    {
        return $this->mismoOwner($user, $meta->owner_id);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, MetaFinanciera $meta): bool
    {
        return $this->mismoOwner($user, $meta->owner_id);
    }

    public function delete(User $user, MetaFinanciera $meta): bool
    {
        return $this->mismoOwner($user, $meta->owner_id);
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
