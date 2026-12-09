<?php

namespace App\Support;

use App\Models\MensajeConversacion;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Mechanisms\HandleComponents\Checksum;

class ChatInbox
{
    public const LABELS = [
        'internal' => 'Interno',
        'marketplace' => 'Marketplace',
        'order' => 'Pedido',
    ];

    public static function handlesRequest(Request $request): bool
    {
        if ($request->routeIs('chat.history')) {
            return true;
        }

        $components = $request->input('components');
        if (! $request->routeIs('*livewire.update') || ! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            $encoded = $component['snapshot'] ?? null;
            $snapshot = is_string($encoded) ? json_decode($encoded, true) : null;
            if (! is_string($snapshot['checksum'] ?? null)
                || ($snapshot['memo']['path'] ?? null) !== 'mensajes-del-chat'
                || ! in_array($snapshot['memo']['name'] ?? null, ['chat-inbox-page', 'app-sidebar', 'app-right-sidebar'], true)) {
                return false;
            }

            Checksum::verify($snapshot);
        }

        return true;
    }

    public function threads(User $user): Builder
    {
        $userId = $user->id;
        $direct = DB::table('mensajes')
            ->selectRaw('MAX(id)')
            ->where(fn (Builder $query) => $query->where('sender_id', $userId)->orWhere('receiver_id', $userId))
            ->groupByRaw('CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END', [$userId]);

        $internal = DB::table('mensajes as latest')
            ->join('users as contact', fn (JoinClause $join) => $join->whereRaw(
                'contact.id = CASE WHEN latest.sender_id = ? THEN latest.receiver_id ELSE latest.sender_id END',
                [$userId]
            ))
            ->whereIn('latest.id', $direct)
            ->selectRaw("'internal' as kind, contact.id as thread_id, contact.name as title, contact.name as contact_name,
                latest.contenido as preview, latest.archivo_path as attachment, latest.created_at as activity_at")
            ->selectSub(DB::table('mensajes')->selectRaw('COUNT(*)')
                ->whereColumn('sender_id', 'contact.id')->where('receiver_id', $userId)->where('leido', false), 'unread');

        $marketplace = DB::table('conversations as thread')
            ->join('public_profiles as store', 'store.id', '=', 'thread.store_profile_id')
            ->leftJoin('users as buyer', 'buyer.id', '=', 'thread.buyer_id')
            ->leftJoin('messages as latest', fn (JoinClause $join) => $join->whereRaw(
                'latest.id = (select id from messages where conversation_id = thread.id order by created_at desc, id desc limit 1)'
            ))
            ->where(fn (Builder $query) => $query->where('thread.buyer_id', $userId)->orWhere('store.user_id', $userId))
            ->selectRaw("'marketplace' as kind, thread.id as thread_id, store.title as title,
                CASE WHEN thread.buyer_id = ? THEN store.title ELSE buyer.name END as contact_name,
                latest.body as preview, latest.image_path as attachment, COALESCE(latest.created_at, thread.created_at) as activity_at", [$userId])
            ->selectSub(DB::table('messages')->selectRaw('COUNT(*)')->whereColumn('conversation_id', 'thread.id')
                ->where('sender_id', '!=', $userId)->whereNull('read_at'), 'unread');

        $orders = DB::table('conversaciones as thread')
            ->leftJoin('users as buyer', 'buyer.id', '=', 'thread.comprador_id')
            ->leftJoin('users as seller', 'seller.id', '=', 'thread.vendedor_id')
            ->leftJoin('mensajes_conversacion as latest', fn (JoinClause $join) => $join->whereRaw(
                'latest.id = (select id from mensajes_conversacion where conversacion_id = thread.id order by created_at desc, id desc limit 1)'
            ))
            ->where(fn (Builder $query) => $query->where('thread.comprador_id', $userId)->orWhere('thread.vendedor_id', $userId))
            ->selectRaw("'order' as kind, thread.id as thread_id, thread.titulo as title,
                CASE WHEN thread.comprador_id = ? THEN seller.name ELSE buyer.name END as contact_name,
                latest.contenido as preview, latest.file_path as attachment, COALESCE(latest.created_at, thread.created_at) as activity_at", [$userId])
            ->selectSub(DB::table('mensajes_conversacion')->selectRaw('COUNT(*)')->whereColumn('conversacion_id', 'thread.id')
                ->where('receiver_id', $userId)->where('leido', false), 'unread');

        return DB::query()->fromSub($internal->unionAll($marketplace)->unionAll($orders), 'inbox');
    }

    public function history(User $user, object $thread): Builder
    {
        $query = match ($thread->kind) {
            'internal' => DB::table('mensajes')->where(fn (Builder $messages) => $messages
                ->where(fn (Builder $pair) => $pair->where('sender_id', $user->id)->where('receiver_id', $thread->thread_id))
                ->orWhere(fn (Builder $pair) => $pair->where('receiver_id', $user->id)->where('sender_id', $thread->thread_id))),
            'order' => DB::table('mensajes_conversacion')->where('conversacion_id', $thread->thread_id),
            'marketplace' => DB::table('messages')->where('conversation_id', $thread->thread_id),
        };

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function markRead(User $user, object $thread): void
    {
        $messages = $this->history($user, $thread)->reorder();
        $changed = $thread->kind === 'marketplace'
            ? $messages->where('sender_id', '!=', $user->id)->whereNull('read_at')->update(['read_at' => now()])
            : $messages->where('receiver_id', $user->id)->where('leido', false)->update(['leido' => true]);

        if ($changed) {
            cache()->forget("user:{$user->id}:unread_messages");
        }
    }

    public function attachmentUrl(object $thread, object $message): ?string
    {
        return match ($thread->kind) {
            'internal' => $message->archivo_path ? asset('storage/'.$message->archivo_path) : null,
            'marketplace' => $message->image_path ? asset('storage/'.$message->image_path) : null,
            'order' => (new MensajeConversacion)->forceFill((array) $message)->attachmentUrl(),
        };
    }

    public function conversationUrl(User $user, object $thread): ?string
    {
        return match ($thread->kind) {
            'internal' => $user->can('general.comunidad.edit')
                ? route('mensajes.index', ['usuario' => $thread->thread_id]) : null,
            'order' => $user->can('comercial.mensajes-marketplace.viewAny')
                ? route('conversaciones-pedidos.show', $thread->thread_id) : null,
            'marketplace' => $user->can('comercial.mensajes-marketplace.viewAny')
                ? route('chat.show', $thread->thread_id) : null,
        };
    }
}
