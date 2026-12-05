<?php

namespace App\Listeners;

use App\Events\SaleCompleted;
use App\Helpers\NotificationHelper;
use App\Models\User;
use App\Notifications\NuevaVentaPosNotification;

class NotifyPosSaleCompleted
{
    public function handle(SaleCompleted $event): void
    {
        $venta = $event->venta;

        if (! $venta->es_pos) {
            return;
        }

        $owner = User::find($venta->owner_id);

        if (! $owner) {
            return;
        }

        NotificationHelper::send($owner, new NuevaVentaPosNotification($venta));
    }
}
