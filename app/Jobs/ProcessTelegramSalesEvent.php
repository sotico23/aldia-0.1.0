<?php

namespace App\Jobs;

use App\Services\TelegramSalesAutomation;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessTelegramSalesEvent implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public array $event) {}

    public function handle(TelegramSalesAutomation $automation): void
    {
        if (! $automation->enabled($this->event['scope'], $this->event['store_id']) || ! $automation->actor($this->event)
            || ! ($token = $automation->botToken($this->event))) {
            return;
        }

        $message = 'No pude completar la solicitud. Intenta nuevamente.';
        try {
            $ticket = Crypt::encryptString(json_encode([
                ...$this->event,
                'expires' => now()->addMinutes(3)->timestamp,
            ], JSON_THROW_ON_ERROR));
            $response = Http::timeout(62)->connectTimeout(5)->withoutRedirecting()
                ->withHeaders(['X-RedCliente-Webhook' => config('services.telegram_sales.secret')])
                ->post(config('services.telegram_sales.webhook'), [
                    'store_id' => $this->event['store_id'],
                    'user_id' => $this->event['user_id'],
                    'ticket' => $ticket,
                ]);
            $reply = $response->json('message');
            if ($response->successful() && is_string($reply) && filled($reply)) {
                $message = Str::limit($reply, 3500);
            }
        } catch (\Throwable $exception) {
            Log::warning('Telegram sales automation request failed', ['type' => $exception::class]);
        }

        app(TelegramService::class)->withToken($token)->sendMessage($this->event['chat_id'], $message, ['parse_mode' => null]);
    }
}
