<?php

namespace App\Console\Commands;

use App\Models\ChannelCredential;
use App\Models\SystemIntegration;
use App\Services\ChannelConfigService;
use App\Services\TelegramService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TelegramSetWebhookCommand extends Command
{
    protected $signature = 'telegram:set-webhook
                            {--bot=global : Bot to configure (global or custom)}
                            {--owner= : Owner id for a custom bot}
                            {--webhook= : Optional assertion of the canonical webhook URL}
                            {--replace-from-digest= : Replace the official webhook only if its current SHA-256 matches}
                            {--digest : Show only the current webhook host, digest and pending updates}
                            {--info : Show getWebhookInfo instead of setting it}';

    protected $description = 'Configure the Telegram bot webhook so /start deep links reach Laravel and close the channel linking cycle';

    public function handle(ChannelConfigService $channels, TelegramService $telegram): int
    {
        $isCustom = $this->option('bot') === 'custom';
        $ownerId = $isCustom ? (int) $this->option('owner') : null;
        $credential = $isCustom
            ? ChannelCredential::where('owner_id', $ownerId)->first()
            : SystemIntegration::firstOrNew(['provider' => ChannelConfigService::CHANNEL_TELEGRAM]);
        $token = $isCustom ? $credential?->telegram_bot_token : $channels->globalTelegram()['bot_token'];

        if (! $token) {
            $this->error($isCustom
                ? 'No se encontró configuración personalizada de Telegram para el propietario.'
                : 'No hay token de bot global configurado.');

            return self::INVALID;
        }

        if ($this->option('digest') || $this->option('info')) {
            return $this->getInfo($token);
        }

        $digest = $this->option('replace-from-digest');
        if ($digest !== null && ($isCustom || ! preg_match('/^[a-f0-9]{64}$/D', $digest))) {
            $this->error('La huella SHA-256 solo se admite para la migración explícita del Bot Oficial.');

            return self::INVALID;
        }

        if ($isCustom && ! $channels->isCustomTelegram($credential)) {
            $this->error('La tienda debe usar el modo Mi Bot Personalizado.');

            return self::INVALID;
        }

        try {
            $telegram->assertBotAvailable($token, $isCustom ? 'custom' : 'official', $ownerId);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $url = $isCustom
            ? route('webhooks.telegram.tenant', ['key' => $channels->ensureWebhookKey($credential, 'telegram_webhook_key')])
            : route('webhooks.telegram.global');

        if ($this->option('webhook') && $this->option('webhook') !== $url) {
            $this->error('Solo se permite la URL oficial de webhook correspondiente a este bot.');

            return self::INVALID;
        }

        $credential->telegram_webhook_secret ??= Str::random(48);
        if (! $isCustom) {
            $credential->telegram_bot_token ??= $token;
            $credential->is_active = true;
        }
        $credential->save();

        $result = $telegram->withToken($token)->setWebhook($url, $credential->telegram_webhook_secret, $digest);
        if ($result['success']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->error('Error al configurar el webhook: '.$result['message']);

        return self::FAILURE;
    }

    protected function getInfo(string $botToken): int
    {
        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withOptions(['verify' => config('services.http_verify_tls')])
                ->get("https://api.telegram.org/bot{$botToken}/getWebhookInfo");

            $body = $response->json();

            if ($response->successful() && ($body['ok'] ?? false)) {
                $info = $body['result'];
                if ($this->option('digest')) {
                    $url = (string) ($info['url'] ?? '');
                    $this->info('Host: '.(parse_url($url, PHP_URL_HOST) ?: '(sin webhook)'));
                    $this->info('SHA-256: '.hash('sha256', $url));
                    $this->info('Actualizaciones pendientes: '.(int) ($info['pending_update_count'] ?? 0));

                    return self::SUCCESS;
                }
                $this->info('Webhook URL: '.($info['url'] ?: '(vacío — sin webhook configurado)'));
                $this->info('Pending updates: '.($info['pending_update_count'] ?? 0));
                $this->info('Último error: '.($info['last_error_message'] ?? 'ninguno'));

                return self::SUCCESS;
            }

            $this->error('Error al consultar getWebhookInfo: '.($body['description'] ?? 'desconocido'));

            return self::FAILURE;
        } catch (ConnectionException $e) {
            $this->error('No se pudo conectar con la API de Telegram. Verifica tu conexión e inténtalo nuevamente.');

            return self::FAILURE;
        }
    }
}
