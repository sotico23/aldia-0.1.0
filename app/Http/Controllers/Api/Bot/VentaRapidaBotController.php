<?php

namespace App\Http\Controllers\Api\Bot;

use App\Exceptions\StockInsufficientException;
use App\Http\Requests\Api\Bot\VentaRapidaRequest;
use App\Models\User;
use App\Services\Api\Bot\VentaBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class VentaRapidaBotController extends BotBaseController
{
    public function __construct(private readonly VentaBotService $ventas) {}

    /**
     * Registra una venta en lenguaje natural enviada por Telegram/n8n.
     */
    public function store(VentaRapidaRequest $request): JsonResponse
    {
        $data = $request->validated();
        $telegramId = trim((string) ($data['telegram_id'] ?? ''));

        if ($telegramId === '') {
            $telegramId = trim((string) ($data['sender_id'] ?? ''));
        }

        $user = User::withoutGlobalScopes()
            ->where('telegram_id', $telegramId)
            ->first();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => "No hay un usuario vinculado al Telegram ID {$telegramId}.",
                'errors' => [],
            ], 403);
        }

        $ownerId = (int) ($user->owner_id ?? $user->id);
        $agentContext = $request->attributes->get('agent_context');

        if ($agentContext !== null && (int) $agentContext->ownerId !== $ownerId) {
            return response()->json([
                'status' => 'error',
                'message' => 'El usuario de Telegram no pertenece al tenant autenticado.',
                'errors' => [],
            ], 403);
        }

        // A partir de aquí la venta se registra a nombre del usuario vinculado
        // a Telegram, no del token técnico que usa n8n.
        Auth::setUser($user);

        try {
            $resultado = $this->ventas->crearVentaRapida($ownerId, (int) $user->id, [
                'cliente_texto' => $data['cliente_texto'] ?? null,
                'items' => $data['items'],
            ]);
        } catch (StockInsufficientException $exception) {
            return response()->json([
                'status' => 'error',
                'tipo' => 'stock',
                'message' => $exception->getMessage(),
                'errors' => [],
            ], 422);
        }

        return response()->json($resultado);
    }
}
