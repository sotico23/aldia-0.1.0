<?php

namespace App\Observers;

use App\Events\NotificationCreated;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

class NotificationBroadcastObserver
{
    /**
     * Publica cada notificación persistida para que el frontend pueda mostrarla
     * en tiempo real por el canal privado `notifications.{userId}`.
     */
    public function created(DatabaseNotification $notification): void
    {
        if (! $notification->notifiable instanceof User) {
            return;
        }

        NotificationCreated::dispatch($notification, $notification->notifiable);
    }
}
