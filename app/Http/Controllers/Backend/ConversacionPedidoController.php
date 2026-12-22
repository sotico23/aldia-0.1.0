<?php

namespace App\Http\Controllers\Backend;

use App\Events\CommunicationMessageSent;
use App\Events\MensajeEnviado;
use App\Events\MensajesLeidos;
use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\Conversacion;
use App\Models\MensajeConversacion;
use App\Models\User;
use App\Notifications\NuevoMensajeChatPedidoNotification;
use App\Scopes\OwnerScope;
use App\Services\UserPushNotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ConversacionPedidoController extends Controller
{
    public function show(Conversacion $conversacion): InertiaResponse
    {
        if (Auth::user()->cannot('view', $conversacion)) {
            abort(403);
        }

        $conversacion->load([
            'pedido' => function ($query) {
                $query->withoutGlobalScope(OwnerScope::class);
            },
            'comprador:id,name',
            'vendedor:id,name',
            'publicProfile' => function ($query) {
                $query->withoutGlobalScope(OwnerScope::class);
            },
            'mensajes' => function ($query) {
                $query->with('sender:id,name,profile_photo_path')->orderBy('created_at')->orderBy('id');
            },
        ]);

        if (! $conversacion->pedido) {
            abort(404, 'Pedido no encontrado');
        }

        $otroUsuario = Auth::id() === $conversacion->comprador_id
            ? $conversacion->vendedor
            : $conversacion->comprador;

        return Inertia::render('marketplace/ChatPedido', [
            'conversacion' => [
                'id' => $conversacion->id,
                'pedido' => [
                    'id' => $conversacion->pedido->id,
                    'numero_pedido' => $conversacion->pedido->numero_pedido,
                    'estado' => $conversacion->pedido->estado,
                    'total' => $conversacion->pedido->total,
                ],
                'comprador' => [
                    'id' => $conversacion->comprador->id,
                    'name' => $conversacion->comprador->name,
                ],
                'publicProfile' => [
                    'id' => $conversacion->publicProfile->id,
                    'title' => $conversacion->publicProfile->title,
                    'slug' => $conversacion->publicProfile->slug,
                    'user_id' => $conversacion->publicProfile->user_id,
                ],
                'otro_usuario' => $otroUsuario ? [
                    'id' => $otroUsuario->id,
                    'name' => $otroUsuario->name,
                ] : null,
            ],
            'mensajes' => $conversacion->mensajes->map(function ($msg) {
                $data = [
                    'id' => $msg->id,
                    'sender_id' => $msg->sender_id,
                    'contenido' => $msg->contenido,
                    'created_at' => $msg->created_at->toISOString(),
                    'sender' => [
                        'id' => $msg->sender->id,
                        'name' => $msg->sender->name,
                        'profile_photo_path' => $msg->sender->profile_photo_path,
                    ],
                ];
                if ($msg->file_path) {
                    $data['file_url'] = $msg->attachmentUrl();
                    $data['file_name'] = $msg->attachmentName();
                    $data['is_image'] = in_array(pathinfo($msg->file_path, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                }

                return $data;
            }),
        ]);
    }

    public function getMensajes(Conversacion $conversacion): JsonResponse
    {
        // Verificar permisos
        if (Auth::user()->cannot('view', $conversacion)) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $mensajes = $conversacion->mensajes()
            ->with('sender:id,name,profile_photo_path')
            ->orderBy('created_at')->orderBy('id')
            ->get();

        $pendientes = $mensajes->filter(fn (MensajeConversacion $mensaje): bool => (int) $mensaje->receiver_id === Auth::id() && ! $mensaje->leido);
        if ($pendientes->isNotEmpty()) {
            try {
                DB::transaction(fn () => $pendientes->each(fn (MensajeConversacion $mensaje) => (clone $mensaje)->update(['leido' => true])));
                $pendientes->each(fn (MensajeConversacion $mensaje) => $mensaje->leido = true);
                rescue(function () use ($conversacion): void {
                    broadcast(new MensajesLeidos($conversacion->id, Auth::id()))->toOthers();
                });
            } catch (QueryException $exception) {
                report($exception);
            }
        }

        return response()->json(['mensajes' => $mensajes->map(fn (MensajeConversacion $mensaje): array => [
            ...$mensaje->toArray(),
            'file_url' => $mensaje->attachmentUrl(),
            'file_name' => $mensaje->attachmentName(),
            'is_image' => $mensaje->file_path && in_array(pathinfo($mensaje->file_path, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
        ])]);
    }

    public function enviarMensaje(Request $request, Conversacion $conversacion, UserPushNotificationService $push): JsonResponse
    {
        // Verificar permisos
        if (Auth::user()->cannot('sendMessage', $conversacion)) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $request->validate([
            'contenido' => 'nullable|string|max:5000',
            'archivo' => MensajeConversacion::ATTACHMENT_RULE,
        ]);

        if (trim((string) $request->contenido) === '' && ! $request->hasFile('archivo')) {
            return response()->json(['error' => 'Debe enviar un mensaje o un archivo'], 422);
        }

        $senderId = Auth::id();
        $receiverId = $senderId === $conversacion->comprador_id ? $conversacion->vendedor_id : $conversacion->comprador_id;

        $filePath = null;
        $fileName = null;
        if ($request->hasFile('archivo')) {
            $file = $request->file('archivo');
            $filePath = $file->store('chat/conversacion_'.$conversacion->id, 'public');
            abort_unless($filePath, 503, 'No se pudo guardar el adjunto.');
            $fileName = MensajeConversacion::originalAttachmentName($file->getClientOriginalName());
        }

        $mensaje = DB::transaction(fn () => MensajeConversacion::create([
            'owner_id' => $conversacion->owner_id,
            'conversacion_id' => $conversacion->id,
            'sender_id' => $senderId,
            'receiver_id' => $receiverId,
            'contenido' => $request->contenido ?? '',
            'file_path' => $filePath,
            'file_name' => $fileName,
        ]));

        $mensaje->load('sender:id,name,profile_photo_path');

        // Notificar al receptor del mensaje
        $receptor = User::find($receiverId);
        if ($receptor) {
            try {
                $conversacion->load('pedido');
                NotificationHelper::send($receptor, new NuevoMensajeChatPedidoNotification($conversacion, $mensaje));
                $push->queue(
                    $receptor,
                    'Nuevo mensaje sobre tu pedido',
                    $mensaje->contenido !== '' ? $mensaje->sender->name.': '.mb_substr($mensaje->contenido, 0, 140) : 'Recibiste un archivo en el chat del pedido.',
                    [
                        'type' => 'mensaje_chat_pedido',
                        'order_id' => $conversacion->pedido->id,
                        'conversation_id' => $conversacion->id,
                        'link' => url('/conversaciones-pedidos/'.$conversacion->id.'/chat'),
                    ],
                );
            } catch (\Exception $e) {
                \Log::error('Error enviando notificación: '.$e->getMessage());
            }
        }

        if ($mensaje->file_path) {
            $mensaje->file_url = $mensaje->attachmentUrl();
            $mensaje->file_name = $mensaje->attachmentName();
            $mensaje->is_image = in_array(pathinfo($mensaje->file_path, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        }

        broadcast(new MensajeEnviado($mensaje, $mensaje->sender))->toOthers();
        broadcast(new CommunicationMessageSent($mensaje, 'order', $conversacion->id, Auth::id()))->toOthers();

        return response()->json(['mensaje' => $mensaje], 201);
    }

    public function editarMensaje(Request $request, Conversacion $conversacion, int $message): JsonResponse
    {
        $validated = $request->validate(['contenido' => ['required', 'string', 'max:5000']]);
        $mensaje = DB::transaction(function () use ($request, $conversacion, $message, $validated): MensajeConversacion {
            $mensaje = $this->mensajePropio($request, $conversacion, $message);
            $mensaje->update(['contenido' => $validated['contenido']]);

            return $mensaje;
        });

        return response()->json(['mensaje' => $mensaje->load('sender:id,name,profile_photo_path')]);
    }

    public function eliminarMensaje(Request $request, Conversacion $conversacion, int $message): JsonResponse
    {
        DB::transaction(fn () => $this->mensajePropio($request, $conversacion, $message)->delete());

        return response()->json(['success' => true]);
    }

    private function mensajePropio(Request $request, Conversacion $conversacion, int $message): MensajeConversacion
    {
        $userId = $request->user()->id;
        abort_unless(in_array($userId, [$conversacion->comprador_id, $conversacion->vendedor_id], true), 403);

        return $conversacion->mensajes()
            ->whereKey($message)
            ->where('sender_id', $userId)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
