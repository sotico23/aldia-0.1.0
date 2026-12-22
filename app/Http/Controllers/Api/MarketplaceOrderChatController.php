<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Backend\ConversacionPedidoController;
use App\Http\Controllers\Controller;
use App\Models\Conversacion;
use App\Models\MensajeConversacion;
use App\Models\Pedido;
use App\Services\UserPushNotificationService;
use App\Scopes\OwnerScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketplaceOrderChatController extends Controller
{
    public function __construct(private ConversacionPedidoController $chat) {}

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $threads = $this->orders($userId)
            ->with(['cliente:id,name', 'pickupStore:id,title', 'conversacion:id,pedido_id,ultimo_mensaje_at'])
            ->orderByDesc('id')
            ->paginate(30)
            ->through(fn (Pedido $pedido): array => [
                'id' => $pedido->id,
                'numero_pedido' => $pedido->numero_pedido,
                'contacto' => (int) $pedido->cliente_id === $userId
                    ? ($pedido->pickupStore?->title ?? 'Vendedor')
                    : ($pedido->cliente?->name ?? 'Comprador'),
                'tipo' => (int) $pedido->cliente_id === $userId ? 'compra' : 'venta',
                'ultimo_mensaje_at' => $pedido->conversacion?->ultimo_mensaje_at,
            ]);

        return response()->json($threads);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        return $this->chat->getMensajes($this->conversation($request, $order));
    }

    public function store(Request $request, int $order, UserPushNotificationService $push): JsonResponse
    {
        return $this->chat->enviarMensaje($request, $this->conversation($request, $order), $push);
    }

    public function update(Request $request, int $order, int $message): JsonResponse
    {
        return $this->chat->editarMensaje($request, $this->conversation($request, $order), $message);
    }

    public function destroy(Request $request, int $order, int $message): JsonResponse
    {
        return $this->chat->eliminarMensaje($request, $this->conversation($request, $order), $message);
    }

    public function attachment(MensajeConversacion $message): StreamedResponse
    {
        $disk = Storage::disk('public');
        abort_unless($message->file_path && $disk->exists($message->file_path), 404);

        $previewType = match (strtolower(pathinfo($message->file_path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };

        return $disk->response($message->file_path, $message->attachmentName(), [
            'Content-Type' => $previewType ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $previewType ? 'inline' : 'attachment');
    }

    private function conversation(Request $request, int $order): Conversacion
    {
        $userId = $request->user()->id;
        $conversation = $this->orders($userId)->findOrFail($order)->ensureOrderConversation();
        abort_unless($conversation && in_array($userId, [$conversation->comprador_id, $conversation->vendedor_id], true), 404);

        return $conversation;
    }

    private function orders(int $userId): Builder
    {
        return Pedido::withoutGlobalScope(OwnerScope::class)
            ->whereNotNull('public_profile_id')
            ->whereNotNull('cliente_id')
            ->where(fn (Builder $query) => $query->where('cliente_id', $userId)->orWhere('user_id', $userId));
    }
}
