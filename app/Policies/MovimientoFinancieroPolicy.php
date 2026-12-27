<?php

namespace App\Policies;

use App\Models\MovimientoFinanciero;
use App\Models\User;

class MovimientoFinancieroPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function delete(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function export(User $user): bool
    {
        return true;
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
