<?php

namespace App\Http\Controllers\Backend;

use App\Events\ChannelConfigurationUpdated;
use App\Http\Controllers\Controller;
use App\Models\AutomationConfig;
use App\Models\ChannelCredential;
use App\Models\SystemIntegration;
use App\Models\WebSetting;
use App\Services\ChannelConfigService;
use App\Services\TelegramService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ChannelCredentialController extends Controller
{
    public function index(): Response
    {
        $ownerId = Auth::user()->getOwnerId();
        $channelConfig = app(ChannelConfigService::class);
        $credentials = ChannelCredential::where('owner_id', $ownerId)->first();
        $automation = AutomationConfig::where('owner_id', $ownerId)->first();
        $webSettings = WebSetting::getSettings();
        $globalWhatsApp = $channelConfig->globalWhatsApp();
        $n8nConfig = SystemIntegration::forProvider('n8n')->first();
        $telegramLink = $channelConfig->telegramLinkState($ownerId, $credentials);

        $credentialsPayload = null;

        if ($credentials || $telegramLink) {
            $credentialsPayload = [
                'telegram_bot_token' => $credentials?->telegram_bot_token ? '••••••••••••••••' : '',
                'telegram_bot_username' => $credentials?->telegram_bot_username ?? '',
                'telegram_chat_id' => $telegramLink['chat_id'] ?? null,
                'telegram_linked_at' => $telegramLink['linked_at'] ?? null,
                'bot_scope' => $telegramLink['bot_scope'] ?? null,
                'linked_by_user_id' => $telegramLink['linked_by_user_id'] ?? null,
                'bot_type' => $credentials?->bot_type ?? ($credentials?->telegram_bot_token ? 'custom' : 'global'),
                'whatsapp_phone_number_id' => $credentials?->whatsapp_phone_number_id ?? '',
                'whatsapp_access_token' => $credentials?->whatsapp_access_token ? '••••••••••••••••' : '',
                'whatsapp_business_id' => $credentials?->whatsapp_business_id ?? '',
                'whatsapp_api_version' => $credentials?->whatsapp_api_version ?? 'v22.0',
                'whatsapp_mode' => $credentials?->whatsapp_mode ?? 'global',
            ];
        }

        return Inertia::render('Backend/ChannelCredentials', [
            'credentials' => $credentialsPayload,
            'telegram_link' => $telegramLink,
            'has_credentials' => $credentials !== null,
            'global_telegram_bot_username' => $channelConfig->globalTelegram()['bot_username'],
            'global_whatsapp' => [
                'phone_number_id' => $globalWhatsApp['phone_number_id'],
                'access_token' => filled($globalWhatsApp['access_token']),
                'business_id' => $globalWhatsApp['business_id'],
                'api_version' => $globalWhatsApp['api_version'] ?? 'v22.0',
                'is_active' => $globalWhatsApp['is_active'],
            ],
            'global_n8n' => [
                'base_url' => $n8nConfig?->base_url ?? null,
                'webhook_url' => $n8nConfig?->webhook_url ?? null,
                'telegram_proxy_url' => $n8nConfig?->telegram_proxy_url ?? null,
                'is_active' => $n8nConfig?->is_active ?? false,
            ],
            'n8n_config' => [
                'n8n_base_url' => $credentials?->n8n_base_url ?? '',
                'n8n_telegram_proxy_webhook_url' => $credentials?->n8n_telegram_proxy_webhook_url ?? '',
                'has_api_key' => $credentials?->n8n_api_key !== null,
            ],
            'app_name' => $webSettings->app_name ?? 'Aldia',
            'automation' => $automation ? [
                'channel' => $automation->channel,
                'frequency' => $automation->frequency,
                'execution_time' => $automation->execution_time,
                'enabled' => $automation->enabled,
                'selected_reports' => $automation->selected_reports ?? [],
                'last_run_at' => $automation->last_run_at?->diffForHumans(),
                'next_run_at' => $automation->next_run_at?->diffForHumans(),
                'last_run_status' => $automation->last_run_status,
            ] : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $ownerId = Auth::user()->getOwnerId();

        $validated = $request->validate([
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_bot_username' => 'nullable|string|max:255',
            'bot_type' => 'nullable|string|in:global,custom',
            'whatsapp_phone_number_id' => 'nullable|string|max:50',
            'whatsapp_access_token' => 'nullable|string',
            'whatsapp_business_id' => 'nullable|string|max:50',
            'whatsapp_api_version' => 'nullable|string|max:20',
            'whatsapp_mode' => 'nullable|string|in:global,custom',
        ]);

        $validated = array_filter($validated, fn ($value) => $value !== null);

        $credentials = ChannelCredential::where('owner_id', $ownerId)->first();

        foreach (['telegram_bot_token', 'whatsapp_access_token'] as $field) {
            if (($validated[$field] ?? null) === '••••••••••••••••') {
                unset($validated[$field]);
            }
        }

        $mode = $validated['bot_type'] ?? $credentials?->bot_type;
        $token = $validated['telegram_bot_token'] ?? $credentials?->telegram_bot_token;
        if ($token && ($mode === 'custom' || isset($validated['telegram_bot_token']))) {
            app(TelegramService::class)->assertBotAvailable($token, 'custom', $ownerId, 'telegram_bot_token');
        }

        if ($credentials?->telegram_bot_token && isset($validated['telegram_bot_token'])
            && Str::before($credentials->telegram_bot_token, ':') !== Str::before($token, ':')) {
            $validated['telegram_bot_id'] = null;
            $validated['telegram_webhook_key'] = null;
            $validated['telegram_webhook_secret'] = null;
        }

        if (isset($validated['bot_type'])) {
            $validated['telegram_mode'] = $validated['bot_type'];
        }

        ChannelCredential::updateOrCreate(['owner_id' => $ownerId], $validated);

        if ($mode === 'custom') {
            event(new ChannelConfigurationUpdated($ownerId, Auth::id(), 'custom'));
        }

        return redirect()->route('channel-credentials.index')
            ->with('success', 'Credenciales guardadas correctamente.');
    }

    public function testTelegram(Request $request, TelegramService $service): JsonResponse
    {
        $data = $request->validate(['telegram_bot_token' => 'nullable|string|max:255']);
        $ownerId = $request->user()->getOwnerId();
        $credential = ChannelCredential::where('owner_id', $ownerId)->first();
        $token = $data['telegram_bot_token'] ?? $credential?->telegram_bot_token;
        if ($token === '••••••••••••••••') {
            $token = $credential?->telegram_bot_token;
        }

        if ($token) {
            $service->assertBotAvailable($token, 'custom', $ownerId, 'telegram_bot_token');
        }
        $result = $service->validateCredentials($token);
        $expectedUrl = $credential?->telegram_webhook_key
            ? route('webhooks.telegram.tenant', ['key' => $credential->telegram_webhook_key])
            : null;

        return response()->json([
            ...$result,
            'token_valid' => $result['success'],
            ...($result['success'] ? $service->webhookStatus($token, $expectedUrl) : ['webhook_status' => 'unknown']),
        ]);
    }

    public function activateTelegramWebhook(Request $request, TelegramService $service, ChannelConfigService $channels): JsonResponse
    {
        $ownerId = $request->user()->getOwnerId();
        $credential = ChannelCredential::where('owner_id', $ownerId)->first();
        if (! $channels->isCustomTelegram($credential)) {
            return response()->json(['success' => false, 'message' => 'Guarda primero las credenciales en Mi Bot Personalizado.'], 422);
        }

        $token = $credential->telegram_bot_token;
        $service->assertBotAvailable($token, 'custom', $ownerId, 'telegram_bot_token');
        $identity = $service->validateCredentials($token);
        if (! $identity['success']) {
            return response()->json([...$identity, 'token_valid' => false], 422);
        }

        $key = $channels->ensureWebhookKey($credential, 'telegram_webhook_key');
        $credential->telegram_webhook_secret ??= Str::random(48);
        $credential->telegram_bot_id = (string) $identity['bot_id'];
        $credential->save();

        $result = $service->withToken($token)->setWebhook(
            route('webhooks.telegram.tenant', ['key' => $key]),
            $credential->telegram_webhook_secret,
        );

        return response()->json([...$result, 'token_valid' => true], $result['success'] ? 200 : 422);
    }

    public function sendTestMessage(Request $request): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();

        $credentials = ChannelCredential::where('owner_id', $ownerId)->first();

        if (! $credentials || ! $credentials->telegram_bot_token) {
            return response()->json([
                'success' => false,
                'message' => 'No hay un Token de Bot de Telegram configurado.',
            ]);
        }

        $telegramLink = app(ChannelConfigService::class)->telegramLinkState($ownerId, $credentials);

        if (! $telegramLink) {
            return response()->json([
                'success' => false,
                'message' => 'No se ha vinculado una cuenta de Telegram. Primero abre el chat del bot y presiona "Iniciar" (/start) o usa el widget de inicio de sesión de Telegram.',
            ]);
        }

        $service = new TelegramService;
        $service->forOwner($ownerId);
        $result = $service->sendMessage($telegramLink['chat_id'], '🤖 Mensaje de prueba desde Aldia');

        return response()->json($result);
    }

    public function testWhatsApp(Request $request, ChannelConfigService $channelConfig): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();

        $validated = $request->validate([
            'mode' => 'nullable|string|in:global,custom',
        ]);

        $config = $this->resolveWhatsAppConfig($ownerId, $validated['mode'] ?? null, $channelConfig);

        if (! $config
            || ! filled($config['access_token'] ?? null)
            || ! filled($config['phone_number_id'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Credenciales de WhatsApp no configuradas.',
            ]);
        }

        $service = (new WhatsAppService)->withConfiguration([
            'access_token' => $config['access_token'],
            'phone_number_id' => $config['phone_number_id'],
            'api_version' => $config['api_version'] ?? 'v22.0',
        ]);

        return response()->json($service->validateCredentials());
    }

    public function sendWhatsAppTestMessage(Request $request, ChannelConfigService $channelConfig): JsonResponse
    {
        $ownerId = Auth::user()->getOwnerId();

        $validated = $request->validate([
            'mode' => 'nullable|string|in:global,custom',
            'whatsapp_phone_number_id' => 'nullable|string|max:50',
            'whatsapp_to' => 'nullable|string|max:50',
        ]);

        $config = $this->resolveWhatsAppConfig($ownerId, $validated['mode'] ?? null, $channelConfig);

        $phoneNumberId = $validated['whatsapp_phone_number_id']
            ?? ($config['phone_number_id'] ?? null);

        if (! $phoneNumberId) {
            return response()->json([
                'success' => false,
                'message' => 'No hay un Phone Number ID de WhatsApp configurado.',
            ]);
        }

        $to = $validated['whatsapp_to'] ?? null;

        if (! $to) {
            return response()->json([
                'success' => false,
                'message' => 'Debes proporcionar un número de WhatsApp destino.',
            ]);
        }

        $service = (new WhatsAppService)->withConfiguration([
            'access_token' => $config['access_token'] ?? null,
            'phone_number_id' => $phoneNumberId,
            'api_version' => $config['api_version'] ?? 'v22.0',
        ]);

        $result = $service->sendMessage($to, '🤖 Mensaje de prueba desde Aldia');

        return response()->json($result);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveWhatsAppConfig(int $ownerId, ?string $mode, ChannelConfigService $channelConfig): ?array
    {
        if ($mode === ChannelConfigService::MODE_GLOBAL) {
            return $channelConfig->globalWhatsApp();
        }

        if ($mode === ChannelConfigService::MODE_CUSTOM) {
            return $channelConfig->customWhatsApp($ownerId);
        }

        return $channelConfig->tenantWhatsApp($ownerId);
    }
}
