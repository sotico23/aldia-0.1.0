<?php

namespace App\Services;

use App\Models\ChannelCredential;
use App\Models\ChannelLink;
use App\Models\SystemIntegration;
use App\Models\WebSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ChannelConfigService
{
    public const CHANNEL_TELEGRAM = 'telegram';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const MODE_GLOBAL = 'global';

    public const MODE_CUSTOM = 'custom';

    public const SCOPE_GLOBAL = 'global';

    /**
     * @return array{bot_token: ?string, bot_username: ?string, webhook_secret: ?string, is_active: bool, source: string}
     */
    public function globalTelegram(): array
    {
        $integration = SystemIntegration::forProvider(self::CHANNEL_TELEGRAM)->first();
        $legacy = WebSetting::getSettings();

        $botToken = $integration?->telegram_bot_token ?: $legacy->global_telegram_bot_token;
        $botUsername = $integration?->telegram_bot_username ?: $legacy->global_telegram_bot_username;

        return [
            'bot_token' => $botToken,
            'bot_username' => $botUsername,
            'webhook_secret' => $integration?->telegram_webhook_secret,
            'is_active' => (bool) ($integration?->is_active ?? filled($botToken)),
            'source' => self::MODE_GLOBAL,
        ];
    }

    /**
     * @return array{phone_number_id: ?string, access_token: ?string, business_id: ?string, api_version: string, verify_token: ?string, app_secret: ?string, webhook_key: ?string, is_active: bool, source: string}
     */
    public function globalWhatsApp(): array
    {
        $integration = SystemIntegration::forProvider(self::CHANNEL_WHATSAPP)->first();
        $legacy = WebSetting::getSettings();

        $accessToken = $integration?->whatsapp_access_token ?: $legacy->whatsapp_access_token;

        return [
            'phone_number_id' => $integration?->whatsapp_phone_number_id ?: $legacy->whatsapp_phone_number_id,
            'access_token' => $accessToken,
            'business_id' => $integration?->whatsapp_business_id ?: $legacy->whatsapp_business_id,
            'api_version' => $integration?->whatsapp_api_version ?: ($legacy->whatsapp_api_version ?: 'v22.0'),
            'verify_token' => $integration?->whatsapp_verify_token,
            'app_secret' => $integration?->whatsapp_app_secret,
            'webhook_key' => $integration?->whatsapp_webhook_key,
            'is_active' => (bool) ($integration?->is_active ?? filled($accessToken)),
            'source' => self::MODE_GLOBAL,
        ];
    }

    /**
     * @return array{owner_id: int, mode: string, bot_token: ?string, bot_username: ?string, bot_id: ?string, webhook_secret: ?string, webhook_key: ?string, is_active: bool, source: string}
     */
    public function tenantTelegram(int $ownerId): array
    {
        $credential = $this->tenantCredential($ownerId);

        if (! $this->isCustomTelegram($credential)) {
            return [
                ...$this->globalTelegram(),
                'owner_id' => $ownerId,
                'mode' => self::MODE_GLOBAL,
                'bot_id' => null,
                'webhook_key' => null,
            ];
        }

        return [
            'owner_id' => $ownerId,
            'mode' => self::MODE_CUSTOM,
            'bot_token' => $credential->telegram_bot_token,
            'bot_username' => $credential->telegram_bot_username,
            'bot_id' => $credential->telegram_bot_id,
            'webhook_secret' => $credential->telegram_webhook_secret,
            'webhook_key' => $credential->telegram_webhook_key,
            'is_active' => filled($credential->telegram_bot_token),
            'source' => self::MODE_CUSTOM,
        ];
    }

    /**
     * @return array{owner_id: int, mode: string, phone_number_id: ?string, access_token: ?string, business_id: ?string, api_version: string, wa_id: ?string, verify_token: ?string, app_secret: ?string, webhook_key: ?string, is_active: bool, source: string}
     */
    public function tenantWhatsApp(int $ownerId): array
    {
        $credential = $this->tenantCredential($ownerId);

        if (! $this->isCustomWhatsApp($credential)) {
            $global = $this->globalWhatsApp();
            $globalReady = filled($global['access_token'] ?? null)
                && filled($global['phone_number_id'] ?? null);

            if (! $globalReady && $credential !== null
                && filled($credential->whatsapp_access_token)
                && filled($credential->whatsapp_phone_number_id)) {
                return $this->customWhatsAppPayload($credential, $ownerId);
            }

            return [
                ...$global,
                'owner_id' => $ownerId,
                'mode' => self::MODE_GLOBAL,
                'wa_id' => null,
                'webhook_key' => null,
            ];
        }

        return $this->customWhatsAppPayload($credential, $ownerId);
    }

    /**
     * Configuración personalizada de WhatsApp del negocio, sin importar el modo
     * guardado. Útil para probar credenciales antes de persistir el cambio.
     *
     * @return array<string, mixed>|null
     */
    public function customWhatsApp(int $ownerId): ?array
    {
        $credential = $this->tenantCredential($ownerId);

        if ($credential === null || ! filled($credential->whatsapp_access_token)) {
            return null;
        }

        return $this->customWhatsAppPayload($credential, $ownerId);
    }

    /**
     * @return array<string, mixed>
     */
    private function customWhatsAppPayload(ChannelCredential $credential, int $ownerId): array
    {
        return [
            'owner_id' => $ownerId,
            'mode' => self::MODE_CUSTOM,
            'phone_number_id' => $credential->whatsapp_phone_number_id,
            'access_token' => $credential->whatsapp_access_token,
            'business_id' => $credential->whatsapp_business_id,
            'api_version' => $credential->whatsapp_api_version ?: 'v22.0',
            'wa_id' => $credential->whatsapp_wa_id,
            'verify_token' => $credential->whatsapp_verify_token,
            'app_secret' => $credential->whatsapp_app_secret,
            'webhook_key' => $credential->whatsapp_webhook_key,
            'is_active' => filled($credential->whatsapp_access_token)
                && filled($credential->whatsapp_phone_number_id),
            'source' => self::MODE_CUSTOM,
        ];
    }

    public function tenantCredential(int $ownerId): ?ChannelCredential
    {
        return ChannelCredential::withoutGlobalScopes()
            ->where('owner_id', $ownerId)
            ->first();
    }

    public function isCustomTelegram(?ChannelCredential $credential): bool
    {
        return $credential !== null
            && $credential->telegram_mode === self::MODE_CUSTOM
            && filled($credential->telegram_bot_token);
    }

    public function isCustomWhatsApp(?ChannelCredential $credential): bool
    {
        return $credential !== null
            && $credential->whatsapp_mode === self::MODE_CUSTOM
            && filled($credential->whatsapp_access_token);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function telegramConfigByWebhookKey(?string $webhookKey): ?array
    {
        if (! $webhookKey || $webhookKey === self::SCOPE_GLOBAL) {
            return $this->globalTelegram();
        }

        $credential = ChannelCredential::withoutGlobalScopes()
            ->where('telegram_webhook_key', $webhookKey)
            ->first();

        if (! $credential) {
            return null;
        }

        return $this->tenantTelegram((int) $credential->owner_id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function whatsAppConfigByWebhookKey(?string $webhookKey): ?array
    {
        if (! $webhookKey || $webhookKey === self::SCOPE_GLOBAL) {
            return $this->globalWhatsApp();
        }

        $credential = ChannelCredential::withoutGlobalScopes()
            ->where('whatsapp_webhook_key', $webhookKey)
            ->first();

        if (! $credential) {
            return null;
        }

        return $this->tenantWhatsApp((int) $credential->owner_id);
    }

    public function botScopeForOwner(int $ownerId): string
    {
        return 'tenant:'.$ownerId;
    }

    public function globalBotScope(): string
    {
        return self::SCOPE_GLOBAL;
    }

    public function resolveBotScope(?ChannelCredential $credential): string
    {
        if ($credential === null || $credential->telegram_mode !== self::MODE_CUSTOM) {
            return self::SCOPE_GLOBAL;
        }

        return $this->botScopeForOwner((int) $credential->owner_id);
    }

    /**
     * Revoca los vínculos activos duplicados de Telegram para un mismo chat,
     * conservando un único vínculo canónico (el más reciente que coincida con
     * la credencial del owner). Evita que n8n reciba múltiples matches para
     * el mismo chat y responda con el error de "múltiples vinculaciones".
     *
     * @return int Cantidad de vínculos revocados.
     */
    public function revokeDuplicateTelegramLinks(): int
    {
        $duplicatedChatIds = ChannelLink::withoutGlobalScopes()
            ->where('channel', self::CHANNEL_TELEGRAM)
            ->whereNull('revoked_at')
            ->select('external_id')
            ->groupBy('external_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('external_id');

        $revoked = 0;

        foreach ($duplicatedChatIds as $chatId) {
            $links = ChannelLink::withoutGlobalScopes()
                ->where('channel', self::CHANNEL_TELEGRAM)
                ->where('external_id', $chatId)
                ->whereNull('revoked_at')
                ->get();

            if ($links->count() < 2) {
                continue;
            }

            $credentials = ChannelCredential::withoutGlobalScopes()
                ->whereIn('owner_id', $links->pluck('owner_id')->unique()->all())
                ->get()
                ->keyBy('owner_id');

            $canonical = $links
                ->sortByDesc(function (ChannelLink $link) use ($chatId, $credentials): string {
                    $credential = $credentials->get($link->owner_id);
                    $credentialMatches = $credential
                        && (string) $credential->telegram_chat_id === (string) $chatId;

                    return sprintf(
                        '%d-%010d-%010d',
                        $credentialMatches ? 1 : 0,
                        $link->linked_at?->getTimestamp() ?? 0,
                        $link->id,
                    );
                })
                ->first();

            $duplicates = $links->where('id', '!=', $canonical->id);

            if ($duplicates->isEmpty()) {
                continue;
            }

            $revoked += ChannelLink::withoutGlobalScopes()
                ->whereIn('id', $duplicates->pluck('id'))
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            foreach ($duplicates->pluck('owner_id')->unique() as $duplicateOwnerId) {
                if ((int) $duplicateOwnerId === (int) $canonical->owner_id) {
                    continue;
                }

                $ownerHasActiveTelegramLink = ChannelLink::withoutGlobalScopes()
                    ->where('owner_id', $duplicateOwnerId)
                    ->where('channel', self::CHANNEL_TELEGRAM)
                    ->whereNull('revoked_at')
                    ->exists();

                if (! $ownerHasActiveTelegramLink) {
                    ChannelCredential::withoutGlobalScopes()
                        ->where('owner_id', $duplicateOwnerId)
                        ->where('telegram_chat_id', (string) $chatId)
                        ->update([
                            'telegram_chat_id' => null,
                            'telegram_linked_at' => null,
                        ]);
                }
            }
        }

        return $revoked;
    }

    /**
     * Devuelve el vínculo activo de Telegram para el owner. Esta es la misma
     * fuente de verdad que consulta n8n (channel_links con revoked_at IS NULL).
     */
    public function activeTelegramLinkForOwner(int $ownerId, ?string $botScope = null): ?ChannelLink
    {
        return ChannelLink::withoutGlobalScopes()
            ->where('owner_id', $ownerId)
            ->where('channel', self::CHANNEL_TELEGRAM)
            ->when($botScope !== null, fn ($query) => $query->where('bot_scope', $botScope))
            ->whereNull('revoked_at')
            ->orderByDesc('linked_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Estado normalizado de vinculación de Telegram para el owner.
     *
     * Prioriza channel_links activos y usa channel_credentials solo como
     * respaldo cuando no existe un vínculo activo.
     *
     * @return array{chat_id: string, linked_at: ?string, bot_scope: ?string, linked_by_user_id: ?int, source: string}|null
     */
    public function telegramLinkState(int $ownerId, ?ChannelCredential $credential = null): ?array
    {
        $link = $this->activeTelegramLinkForOwner($ownerId);

        if ($link) {
            return [
                'chat_id' => (string) $link->external_id,
                'linked_at' => $link->linked_at?->toIso8601String(),
                'bot_scope' => $link->bot_scope,
                'linked_by_user_id' => $link->linked_by_user_id !== null
                    ? (int) $link->linked_by_user_id
                    : null,
                'source' => 'channel_links',
            ];
        }

        $credential ??= $this->tenantCredential($ownerId);

        if ($credential && filled($credential->telegram_chat_id)) {
            return [
                'chat_id' => (string) $credential->telegram_chat_id,
                'linked_at' => $credential->telegram_linked_at?->toIso8601String(),
                'bot_scope' => $this->resolveBotScope($credential),
                'linked_by_user_id' => null,
                'source' => 'channel_credentials',
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeTelegramLink(string $botScope, string $externalId): ?array
    {
        $link = ChannelLink::withoutGlobalScopes()
            ->where('channel', self::CHANNEL_TELEGRAM)
            ->where('bot_scope', $botScope)
            ->where('external_id', $externalId)
            ->active()
            ->first();

        if (! $link) {
            return null;
        }

        return [
            'owner_id' => $link->owner_id,
            'linked_by_user_id' => $link->linked_by_user_id,
            'metadata' => $link->metadata,
        ];
    }

    public function ensureWebhookKey(Model $model, string $column): string
    {
        $current = $model->getAttribute($column);

        if (filled($current)) {
            return $current;
        }

        do {
            $key = Str::random(48);
        } while ($model->newQuery()->where($column, $key)->exists());

        $model->setAttribute($column, $key);

        return $key;
    }
}
