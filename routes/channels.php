<?php

use App\Models\Conversacion;
use App\Models\Conversation;
use App\Models\PublicProfile;
use App\Models\Repartidor;
use App\Scopes\OwnerScope;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversacion.{id}', function ($user, $id) {
    $conversacion = Conversacion::find($id);
    if (! $conversacion) {
        return false;
    }

    return (int) $user->id === (int) $conversacion->comprador_id
        || (int) $user->id === (int) $conversacion->vendedor_id;
});

Broadcast::channel('conversation.{id}', function ($user, $id) {
    $conversation = Conversation::find($id);
    if (! $conversation) {
        return false;
    }

    $profile = PublicProfile::withoutGlobalScope(OwnerScope::class)->find($conversation->store_profile_id);

    return (int) $user->id === (int) $conversation->buyer_id
        || ($profile && (int) $user->id === (int) $profile->user_id);
});

Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('communication.internal.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('delivery.{ownerId}.positions', function ($user, $ownerId) {
    return (int) $user->getOwnerId() === (int) $ownerId;
});

Broadcast::channel('delivery.{ownerId}.orders', function ($user, $ownerId) {
    return (int) $user->getOwnerId() === (int) $ownerId;
});

Broadcast::channel('presence-conversation.{id}', function ($user, $id) {
    $conversacion = Conversacion::find($id);
    if ($conversacion) {
        $allowed = (int) $user->id === (int) $conversacion->comprador_id
            || (int) $user->id === (int) $conversacion->vendedor_id;
        if ($allowed) {
            return [
                'id' => $user->id,
                'name' => $user->name,
            ];
        }
    }

    $conversation = Conversation::find($id);
    if ($conversation) {
        $profile = PublicProfile::withoutGlobalScope(OwnerScope::class)->find($conversation->store_profile_id);
        $allowed = (int) $user->id === (int) $conversation->buyer_id
            || ($profile && (int) $user->id === (int) $profile->user_id);
        if ($allowed) {
            return [
                'id' => $user->id,
                'name' => $user->name,
            ];
        }
    }

    return false;
});

// Real-time channels for new features
Broadcast::channel('notifications.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

Broadcast::channel('delivery.driver.{driverId}', function ($user, $driverId) {
    // La app movil suscribe con el id del repartidor (repartidores.id), mientras
    // que algunos eventos publican con el id del usuario vinculado. Aceptar
    // ambos mantiene las suscripciones validas sin relajar el aislamiento:
    // el repartidor debe pertenecer al mismo tenant del usuario autenticado.
    if ((int) $user->id === (int) $driverId) {
        return true;
    }

    $repartidor = Repartidor::withoutGlobalScope(OwnerScope::class)
        ->whereKey($driverId)
        ->first();

    return $repartidor !== null
        && (int) $repartidor->user_id === (int) $user->id
        && (int) $repartidor->owner_id === (int) $user->getOwnerId();
});

// Tablero de reportes viales compartido por los repartidores autenticados.
Broadcast::channel('delivery.map.reports', function ($user) {
    return (bool) $user->is_active;
});

Broadcast::channel('delivery.reports', function ($user) {
    return (bool) $user->is_active;
});

Broadcast::channel('delivery.orders.{orderId}', function ($user, $orderId) {
    return (int) $user->id === (int) $orderId;
});

/**
 * Canal de la bolsa de ofertas (pool) de entregas.
 * Cualquier repartidor del mismo tenant puede suscribirse para recibir
 * alertas en tiempo real cuando una entrega se libera al pool.
 */
Broadcast::channel('delivery.pool.{ownerId}', function ($user, $ownerId) {
    if ((int) $user->getOwnerId() === (int) $ownerId) {
        return true;
    }
    // Repartidores con rol o freelancers aprobados pueden suscribirse a la bolsa abierta
    if ($user->hasRole('Repartidor') || ($user->driver_type ?? null) === 'freelancer') {
        return true;
    }
    return false;
});

Broadcast::channel('chat.conversation.{id}', function ($user, $id) {
    $conversacion = Conversacion::find($id);
    if (! $conversacion) {
        return false;
    }

    $profile = PublicProfile::withoutGlobalScope(OwnerScope::class)->find($conversacion->public_profile_id);

    return (int) $user->id === (int) $conversacion->comprador_id
        || (int) $user->id === (int) $conversacion->vendedor_id;
});
