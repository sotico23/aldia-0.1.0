<?php

namespace App\Http\Controllers\Backend;

use App\Events\ChannelConfigurationUpdated;
use App\Http\Controllers\Controller;
use App\Models\ChannelCredential;
use App\Models\ChannelLink;
use App\Models\TelegramLinkingToken;
use App\Services\ChannelConfigService;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TelegramLinkingController extends Controller
{
    /**
     * Atiende el enlace de vinculación abierto en el navegador.
     *
     * Siempre retorna un redirect (nunca una página en blanco). Si el token es
     * válido se redirige a canales pidiendo confirmar en Telegram; si no, se
     * informa que el enlace expiró o es inválido.
     */
    public function confirmLink(string $token): RedirectResponse
    {
        $linkingToken = TelegramLinkingToken::whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('token', $token)
            ->first();

        if (! $linkingToken) {
            return redirect()->route('channel-credentials.index')
                ->with('error', 'El enlace de vinculación es inválido o ha expirado.');
        }

        return redirect()->route('channel-credentials.index')
            ->with('success', 'Enlace generado. Por favor confirma enviando el comando /start en Telegram.');
    }

    /**
     * Genera el token y la URL profunda de Telegram (https://t.me/bot?start=token)
     */
    public function generateLink(Request $request, TelegramService $telegramService): JsonResponse
    {
        try {
            $ownerId = Auth::user()->getOwnerId();

            // Sincroniza 'type' o 'bot_type' enviados por Axios en el frontend
            $type = $request->input('bot_type', $request->input('type', 'global'));

            $result = $telegramService->generateLinkingToken($ownerId, $type, Auth::id());

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'Error al generar el enlace de vinculación.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'telegram_url' => $result['telegram_url'],
                'token' => $result['token'],
                'bot_username' => $result['bot_username'],
                'bot_type' => $result['bot_type'],
                'expires_at' => $result['expires_at']?->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error('Telegram linking error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error interno al generar el enlace de vinculación: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Estado de vinculación del chat de Telegram del owner autenticado.
     *
     * Devuelve JSON plano para que la UI pueda consultarlo por polling sin
     * depender de una respuesta Inertia (que sin cabecera X-Inertia entrega
     * HTML y rompe el parseo JSON en el navegador).
     */
    public function status(): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();
        $credential = ChannelCredential::where('owner_id', $ownerId)->first();
        $chatId = $credential?->telegram_chat_id;

        return response()->json([
            'linked' => filled($chatId),
            'chat_id' => $chatId ?? null,
            'linked_at' => $credential?->telegram_linked_at?->toIso8601String(),
            'bot_type' => $credential?->bot_type,
            'bot_username' => $credential?->telegram_bot_username,
        ]);
    }

    /**
     * Desvincula la cuenta de Telegram del owner: limpia el chat_id vinculado
     * en ChannelCredential. Los tokens existentes del owner se invalidan para
     * que ningún /start pendiente vuelva a vincular la cuenta.
     */
    public function unlinkTelegram(): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();

        $credentials = ChannelCredential::where('owner_id', $ownerId)->first();
        $wasLinked = filled($credentials?->telegram_chat_id);

        if ($credentials) {
            $credentials->update([
                'telegram_chat_id' => null,
                'telegram_linked_at' => null,
            ]);
        }

        // Revoca los vínculos activos del owner en cualquier bot (oficial y
        // personalizado) para que el bot deje de reconocer el chat.
        $revokedLinks = ChannelLink::withoutGlobalScopes()
            ->where('owner_id', $ownerId)
            ->where('channel', ChannelConfigService::CHANNEL_TELEGRAM)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        // Invalidar cualquier token activo pendiente del owner.
        $invalidated = TelegramLinkingToken::withoutGlobalScopes()
            ->where('owner_id', $ownerId)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()->subSecond()]);

        Log::info('Telegram account unlinked', [
            'owner_id' => $ownerId,
            'was_linked' => $wasLinked,
            'revoked_links' => $revokedLinks,
            'invalidated_tokens' => $invalidated,
        ]);

        return response()->json([
            'success' => true,
            'was_linked' => $wasLinked,
            'message' => $wasLinked
                ? 'Cuenta de Telegram desvinculada correctamente.'
                : 'No había una cuenta de Telegram vinculada.',
        ]);
    }

    /**
     * Desconecta el bot personalizado del owner: elimina el webhook en
     * Telegram, limpia token/username y deja la cuenta usando el bot oficial.
     * También desvincula el chat y revoca los enlaces activos.
     */
    public function disconnectBot(TelegramService $telegramService): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();
        $credentials = ChannelCredential::where('owner_id', $ownerId)->first();
        $wasConnected = filled($credentials?->telegram_bot_token)
            || filled($credentials?->telegram_bot_username);

        if (! $credentials) {
            return response()->json([
                'success' => true,
                'was_connected' => false,
                'message' => 'No había un bot personalizado conectado.',
            ]);
        }

        if (filled($credentials->telegram_bot_token)) {
            $result = $telegramService->deleteWebhook($credentials->telegram_bot_token);

            if (! ($result['success'] ?? false)) {
                Log::warning('Telegram custom bot webhook could not be deleted', [
                    'owner_id' => $ownerId,
                    'message' => $result['message'] ?? null,
                ]);
            }
        }

        $revokedLinks = 0;
        $invalidated = 0;

        DB::transaction(function () use ($credentials, $ownerId, &$revokedLinks, &$invalidated): void {
            $credentials->update([
                'telegram_bot_token' => null,
                'telegram_bot_username' => null,
                'telegram_bot_id' => null,
                'telegram_webhook_secret' => null,
                'telegram_webhook_key' => null,
                'telegram_chat_id' => null,
                'telegram_linked_at' => null,
                'bot_type' => 'global',
                'telegram_mode' => 'global',
            ]);

            $revokedLinks = ChannelLink::withoutGlobalScopes()
                ->where('owner_id', $ownerId)
                ->where('channel', ChannelConfigService::CHANNEL_TELEGRAM)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $invalidated = TelegramLinkingToken::withoutGlobalScopes()
                ->where('owner_id', $ownerId)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()->subSecond()]);
        });

        // Avisa a n8n para que el tenant vuelva a operar con el bot oficial.
        event(new ChannelConfigurationUpdated($ownerId, Auth::id(), 'global'));

        Log::info('Telegram custom bot disconnected', [
            'owner_id' => $ownerId,
            'was_connected' => $wasConnected,
            'revoked_links' => $revokedLinks,
            'invalidated_tokens' => $invalidated,
        ]);

        return response()->json([
            'success' => true,
            'was_connected' => $wasConnected,
            'message' => $wasConnected
                ? 'Bot personalizado desconectado. Ahora usas el Bot Oficial.'
                : 'No había un bot personalizado conectado.',
        ]);
    }
}
