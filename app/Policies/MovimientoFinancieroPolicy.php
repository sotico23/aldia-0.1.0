<?php

namespace App\Policies;

use App\Models\MovimientoFinanciero;
use App\Models\User;

class MovimientoFinancieroPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('libro-diario.movimientos.viewAny');
    }

    public function view(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $user->can('libro-diario.movimientos.view')
            && $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function create(User $user): bool
    {
        return $user->can('libro-diario.movimientos.create');
    }

    public function update(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $user->can('libro-diario.movimientos.edit')
            && $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function delete(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $user->can('libro-diario.movimientos.delete')
            && $this->mismoOwner($user, $movimiento->owner_id);
    }

    public function export(User $user): bool
    {
        return $user->can('libro-diario.movimientos.export');
    }

    private function mismoOwner(User $user, ?int $ownerId): bool
    {
        return $ownerId !== null && $ownerId === $user->getOwnerId();
    }
}
