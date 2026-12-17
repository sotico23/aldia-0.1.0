<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use App\Services\TelegramSalesAutomation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class TelegramSalesAutomationController extends Controller
{
    public function __invoke(Request $request, TelegramSalesAutomation $automation): JsonResponse
    {
        try {
            $event = json_decode(Crypt::decryptString((string) $request->bearerToken()), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(401);
        }

        abort_unless(is_array($event) && ($event['expires'] ?? 0) >= now()->timestamp
            && isset($event['scope'], $event['chat_id'], $event['store_id'], $event['user_id'], $event['action'], $event['bot_id'], $event['id'], $event['query'])
            && in_array($event['action'], ['stock', 'precio', 'photo'], true)
            && $automation->enabled($event['scope'], $event['store_id']), 401);
        $user = $automation->actor($event);
        abort_unless($user && $automation->botToken($event), 403);

        try {
            return response()->json($automation->execute($event, $user));
        } catch (AuthorizationException) {
            return response()->json(['message' => 'Tu usuario no tiene permiso para esta operación.']);
        } catch (\Throwable $exception) {
            Log::warning('Telegram sales automation processing failed', ['type' => $exception::class]);

            return response()->json(['message' => 'No pude procesar la solicitud. Revisa la imagen o la configuración del proveedor y vuelve a intentar.']);
        }
    }
}
