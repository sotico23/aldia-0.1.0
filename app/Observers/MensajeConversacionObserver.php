<?php

namespace App\Observers;

use App\Models\CommunicationConversation;
use App\Models\CommunicationMessage;
use App\Models\MensajeConversacion;

class MensajeConversacionObserver
{
    public function created(MensajeConversacion $mensaje): void
    {
        $conversacion = $mensaje->conversacion;

        if (! $conversacion) {
            return;
        }

        $unified = CommunicationConversation::firstOrCreate(
            [
                'type' => 'order',
                'metadata->legacy_id' => $conversacion->id,
                'metadata->table' => 'conversaciones',
            ],
            [
                'type' => 'order',
                'title' => $conversacion->titulo ?? 'Pedido #'.($conversacion->pedido_id ?? $conversacion->id),
                'metadata' => [
                    'legacy_id' => $conversacion->id,
                    'table' => 'conversaciones',
                    'pedido_id' => $conversacion->pedido_id,
                    'public_profile_id' => $conversacion->public_profile_id,
                    'comprador_id' => $conversacion->comprador_id,
                    'vendedor_id' => $conversacion->vendedor_id,
                    'owner_id' => $conversacion->owner_id,
                ],
            ]
        );

        CommunicationMessage::create([
            'communication_conversation_id' => $unified->id,
            'legacy_order_message_id' => $mensaje->id,
            'type' => 'order',
            'sender_id' => $mensaje->sender_id,
            'receiver_id' => $mensaje->receiver_id,
            'content' => $mensaje->contenido ?? '',
            'file_path' => $mensaje->file_path,
            'file_name' => $mensaje->attachmentName(),
            'read_at' => $mensaje->leido ? now() : null,
        ]);

        $conversacion->update(['ultimo_mensaje_at' => $mensaje->created_at]);
    }

    public function updated(MensajeConversacion $mensaje): void
    {
        $this->mirror($mensaje)?->update([
            'legacy_order_message_id' => $mensaje->id,
            'content' => $mensaje->contenido,
            ...($mensaje->wasChanged('leido') ? ['read_at' => $mensaje->leido ? $mensaje->updated_at : null] : []),
        ]);
    }

    public function deleting(MensajeConversacion $mensaje): void
    {
        $this->mirror($mensaje)?->delete();
    }

    public function deleted(MensajeConversacion $mensaje): void
    {
        $conversacion = $mensaje->conversacion;
        $conversacion?->update(['ultimo_mensaje_at' => $conversacion->mensajes()->max('created_at')]);
    }

    private function mirror(MensajeConversacion $mensaje): ?CommunicationMessage
    {
        $linked = CommunicationMessage::where('legacy_order_message_id', $mensaje->id)->first();
        if ($linked) {
            return $linked;
        }

        $unified = CommunicationConversation::where('type', 'order')
            ->where('metadata->legacy_id', $mensaje->conversacion_id)
            ->where('metadata->table', 'conversaciones')
            ->first();

        if (! $unified) {
            return null;
        }

        $matches = CommunicationMessage::where('communication_conversation_id', $unified->id)
            ->whereNull('legacy_order_message_id')
            ->where('sender_id', $mensaje->sender_id)
            ->where('receiver_id', $mensaje->receiver_id)
            ->where('created_at', $mensaje->created_at)
            ->where('content', $mensaje->getOriginal('contenido') ?? '')
            ->where('file_path', $mensaje->file_path)
            ->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
