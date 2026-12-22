<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()->paginate(30);

        return response()->json([
            'data' => $notifications->getCollection()->map(function ($notification): array {
                $data = $notification->data;
                $conversationId = $data['conversacion_id'] ?? $data['conversation_id'] ?? null;
                $orderId = $data['pedido_id'] ?? $data['order_id'] ?? null;
                $link = $data['link'] ?? null;

                if (is_string($link) && preg_match('#/conversaciones-pedidos/(\d+)/chat#', $link, $matches)) {
                    $conversationId ??= (int) $matches[1];
                }
                if (is_string($link) && preg_match('#/pedidos/(\d+)(?:$|[/?\\#])#', $link, $matches)) {
                    $orderId ??= (int) $matches[1];
                }

                return [
                    'id' => $notification->id,
                    'type' => $notification->type,
                    'data' => $data,
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at,
                    'destination' => $conversationId !== null
                        ? ['type' => 'chat', 'order_id' => $orderId, 'conversation_id' => $conversationId]
                        : ($orderId !== null ? ['type' => 'order', 'order_id' => $orderId] : null),
                ];
            }),
            'current_page' => $notifications->currentPage(),
            'last_page' => $notifications->lastPage(),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        return response()->json(['success' => true]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }
}
