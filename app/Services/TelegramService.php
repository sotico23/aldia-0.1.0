<?php

namespace App\Services;

use App\Models\ChannelCredential;
use App\Models\SystemIntegration;
use App\Models\TelegramLinkingToken;
use App\Models\WebSetting;
use App\Scopes\OwnerScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TelegramService
{
    protected ?ChannelCredential $credentials = null;

    protected ?string $tokenOverride = null;

    public function __construct(?int $ownerId = null)
    {
        if ($ownerId) {
            $this->credentials = ChannelCredential::where('owner_id', $ownerId)->first();
        }
    }

    public function forOwner(int $ownerId): static
    {
        $this->credentials = ChannelCredential::where('owner_id', $ownerId)->first();

        return $this;
    }

    public function getToken(): ?string
    {
        return $this->tokenOverride ?: $this->credentials?->telegram_bot_token;
    }

    public function withToken(string $token): static
    {
        $this->tokenOverride = $token;

        return $this;
    }

    protected function getBaseUrl(): string
    {
        $token = $this->getToken();

        if (! $token) {
            throw new \RuntimeException('Telegram bot token not configured.');
        }

        return "https://api.telegram.org/bot{$token}";
    }

    public function validateCredentials(?string $token = null): array
    {
        $botToken = $token ?? $this->getToken();

        if (! $botToken) {
            return [
                'success' => false,
                'message' => 'No hay token de bot configurado.',
            ];
        }

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->get("https://api.telegram.org/bot{$botToken}/getMe");

            $result = $response->json();

            if ($response->successful() && ($result['ok'] ?? false)) {
                $botInfo = $result['result'];

                return [
                    'success' => true,
                    'message' => "Conexión exitosa! Bot @{$botInfo['username']}",
                    'bot_username' => $botInfo['username'],
                    'bot_id' => $botInfo['id'],
                    'bot_name' => $botInfo['first_name'] ?? '',
                ];
            }

            return [
                'success' => false,
                'message' => $result['description'] ?? 'Error al validar el token de Telegram.',
            ];
        } catch (\Exception) {
            return [
                'success' => false,
                'message' => 'No se pudo conectar con la API de Telegram.',
            ];
        }
    }

    public function getBotInfo(): array
    {
        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->get($this->getBaseUrl().'/getMe');

            $result = $response->json();

            if ($response->successful() && ($result['ok'] ?? false)) {
                return $result['result'];
            }

            return [];
        } catch (\Exception $e) {
            Log::error('Telegram getBotInfo error', ['error' => $e->getMessage()]);

            return [];
        }
    }

    public function webhookStatus(string $token, ?string $expectedUrl): array
    {
        $info = $this->webhookInfo($token);

        return ['webhook_status' => match (true) {
            $info === null => 'unknown',
            $info === '' => 'missing',
            $expectedUrl === null || ! hash_equals($expectedUrl, $info) => 'different',
            default => 'registered',
        }];
    }

    private function webhookInfo(string $token): ?string
    {
        try {
            $response = Http::timeout(10)->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->get("https://api.telegram.org/bot{$token}/getWebhookInfo");
            $url = $response->json('result.url');

            return $response->successful() && $response->json('ok') && is_string($url) ? $url : null;
        } catch (\Exception) {
            return null;
        }
    }

    public function assertBotAvailable(string $token, string $purpose, ?int $ownerId = null, string $field = 'bot_token'): void
    {
        $settings = WebSetting::getSettings();
        $botId = static fn (?string $value): string => explode(':', trim((string) $value), 2)[0];
        $id = $botId($token);
        $official = [
            SystemIntegration::forProvider('telegram')->first()?->telegram_bot_token,
            $settings->global_telegram_bot_token,
            config('services.telegram.bot_token'),
        ];
        $login = [$settings->telegram_login_bot_token, config('services.telegram.client_secret')];
        $used = ($purpose !== 'official' && in_array($id, array_map($botId, $official), true))
            || ($purpose !== 'login' && in_array($id, array_map($botId, $login), true));

        if (! $used) {
            $used = ChannelCredential::withoutGlobalScope(OwnerScope::class)->whereNotNull('telegram_bot_token')
                ->when($ownerId !== null, fn ($query) => $query->where('owner_id', '!=', $ownerId))
                ->cursor()
                ->contains(fn (ChannelCredential $credential): bool => $botId($credential->telegram_bot_token) === $id);
        }

        if ($used) {
            throw ValidationException::withMessages([$field => 'Este bot ya corresponde a otro canal o tienda. Usa un bot dedicado.']);
        }
    }

    public function setWebhook(string $webhookUrl, string $secret, ?string $replaceFromDigest = null): array
    {
        $token = $this->getToken();

        if (! $token) {
            return [
                'success' => false,
                'message' => 'No hay token de bot configurado.',
            ];
        }

        $botId = explode(':', $token, 2)[0];

        return Cache::lock('telegram:webhook:'.hash('sha256', $botId), 30)
            ->get(fn (): array => $this->registerWebhook($token, $webhookUrl, $secret, $replaceFromDigest)) ?: [
                'success' => false,
                'webhook_status' => 'unknown',
                'message' => 'Ya se está configurando el webhook de este bot. Intenta nuevamente.',
            ];
    }

    private function registerWebhook(string $token, string $webhookUrl, string $secret, ?string $replaceFromDigest): array
    {
        $current = $this->webhookInfo($token);
        $different = $current !== null && $current !== '' && $current !== $webhookUrl;
        $matches = $replaceFromDigest !== null && $current !== null
            && hash_equals($replaceFromDigest, hash('sha256', $current));
        if ($current === null || ($different && ! $matches) || ($replaceFromDigest !== null && ! $matches)) {
            return [
                'success' => false,
                'webhook_status' => $current === null ? 'unknown' : 'different',
                'message' => $current !== null
                    ? 'Este bot ya tiene otro webhook activo. Revisa su configuración antes de migrarlo.'
                    : 'No se pudo consultar el webhook actual. Intenta nuevamente.',
            ];
        }

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->post("https://api.telegram.org/bot{$token}/setWebhook", [
                    'url' => $webhookUrl,
                    'secret_token' => $secret,
                ]);

            $result = $response->json();

            if ($response->successful() && ($result['ok'] ?? false)) {
                Log::info('Telegram webhook set successfully');

                return [
                    'success' => true,
                    'webhook_status' => 'registered',
                    'message' => 'Webhook configurado correctamente.',
                ];
            }

            return [
                'success' => false,
                'webhook_status' => 'failed',
                'message' => $result['description'] ?? 'Error al configurar el webhook.',
            ];
        } catch (\Exception) {
            return [
                'success' => false,
                'webhook_status' => 'unknown',
                'message' => 'Error de conexión al configurar el webhook.',
            ];
        }
    }

    /**
     * Elimina el webhook del bot en Telegram (best-effort).
     *
     * @return array{success: bool, message?: string}
     */
    public function deleteWebhook(string $token): array
    {
        if (! $token) {
            return [
                'success' => false,
                'message' => 'No hay token de bot configurado.',
            ];
        }

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->post("https://api.telegram.org/bot{$token}/deleteWebhook");

            $result = $response->json();

            if ($response->successful() && ($result['ok'] ?? false)) {
                Log::info('Telegram webhook deleted successfully');

                return [
                    'success' => true,
                    'message' => 'Webhook eliminado correctamente.',
                ];
            }

            return [
                'success' => false,
                'message' => $result['description'] ?? 'Error al eliminar el webhook.',
            ];
        } catch (\Exception) {
            return [
                'success' => false,
                'message' => 'Error de conexión al eliminar el webhook.',
            ];
        }
    }

    /**
     * Genera un token de vinculación de 15 minutos para el owner, invalidando
     * cualquier token previo activo (no usado y no expirado) del mismo owner.
     *
     * Resuelve el bot según el tipo: 'global' usa el bot oficial configurado en
     * Configuración Web; cualquier otro valor usa el bot personalizado del
     * tenant (con fallback al bot oficial si no tiene bot propio).
     *
     * @return array{success: bool, message?: string, telegram_url?: string, token?: string, bot_username?: string, bot_type?: string, expires_at?: Carbon}
     */
    public function generateLinkingToken(int $ownerId, string $botType = 'custom', ?int $userId = null): array
    {
        $globalUsername = SystemIntegration::forProvider('telegram')->value('telegram_bot_username')
            ?: WebSetting::getSettings()?->global_telegram_bot_username
            ?: config('services.telegram.default_bot_username');

        if ($botType === 'global' || $botType === 'oficial') {
            $botUsername = $globalUsername;

            if (! $botUsername) {
                Log::warning('Telegram: no global bot configured for linking', [
                    'owner_id' => $ownerId,
                ]);

                return [
                    'success' => false,
                    'message' => 'No hay un bot oficial configurado en la plataforma. Por favor configúralo en Configuración Web.',
                ];
            }
        } else {
            $credentials = ChannelCredential::where('owner_id', $ownerId)->first();
            $botUsername = $credentials?->telegram_bot_username;

            // Fallback al bot oficial si el tenant no tiene bot personalizado.
            if (! $botUsername) {
                $botUsername = $globalUsername;

                if (! $botUsername) {
                    Log::warning('Telegram: no bot configured for linking', [
                        'owner_id' => $ownerId,
                    ]);

                    return [
                        'success' => false,
                        'message' => 'No hay un bot de Telegram configurado. Guarda las credenciales del bot primero.',
                    ];
                }

                $botType = 'global';
            }
        }

        $botScope = $botType === 'global' || $botType === 'oficial'
            ? ChannelConfigService::SCOPE_GLOBAL
            : 'tenant:'.$ownerId;

        $invalidated = TelegramLinkingToken::query()
            ->where('owner_id', $ownerId)
            ->where('channel', ChannelConfigService::CHANNEL_TELEGRAM)
            ->where(function ($query) use ($botScope) {
                $query->where('bot_scope', $botScope)
                    ->orWhereNull('bot_scope');
            })
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()->subSecond()]);

        if ($invalidated > 0) {
            Log::info('Telegram: tokens previos invalidados', [
                'owner_id' => $ownerId,
                'count' => $invalidated,
            ]);
        }

        $token = TelegramLinkingToken::generateToken();
        $expiresAt = now()->addMinutes(15);

        TelegramLinkingToken::create([
            'owner_id' => $ownerId,
            'user_id' => $userId,
            'token' => $token,
            'channel' => ChannelConfigService::CHANNEL_TELEGRAM,
            'bot_scope' => $botScope,
            'bot_type' => $botType,
            'expires_at' => $expiresAt,
        ]);

        $telegramUrl = 'https://t.me/'.ltrim($botUsername, '@')."?start={$token}";

        Log::info('Telegram linking token generated', [
            'owner_id' => $ownerId,
            'user_id' => $userId,
            'bot_scope' => $botScope,
            'bot_type' => $botType,
            'bot_username' => $botUsername,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return [
            'success' => true,
            'telegram_url' => $telegramUrl,
            'token' => $token,
            'bot_username' => $botUsername,
            'bot_type' => $botType,
            'expires_at' => $expiresAt,
        ];
    }

    public function sendMessage(string $chatId, string $message, array $options = []): array
    {
        try {
            $payload = array_merge([
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true,
            ], $options);

            $response = Http::timeout(15)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->post($this->getBaseUrl().'/sendMessage', $payload);

            $result = $response->json();

            if ($response->successful() && ($result['ok'] ?? false)) {
                $messageId = $result['result']['message_id'] ?? null;

                Log::info('Telegram sendMessage success', [
                    'chat_id' => $chatId,
                    'message_id' => $messageId,
                ]);

                return [
                    'success' => true,
                    'message_id' => $messageId,
                    'chat_id' => $chatId,
                ];
            }

            Log::warning('Telegram sendMessage failed', [
                'chat_id' => $chatId,
                'error' => $result['description'] ?? 'Unknown error',
            ]);

            return [
                'success' => false,
                'message' => $result['description'] ?? 'Error al enviar mensaje.',
            ];
        } catch (\Exception $e) {
            Log::error('Telegram sendMessage error', [
                'chat_id' => $chatId,
                'type' => $e::class,
            ]);

            return [
                'success' => false,
                'message' => 'Error de conexión con Telegram.',
            ];
        }
    }
}
