<?php

namespace App\Services;

use App\Jobs\SendUserPushNotification;
use App\Models\PushDevice;
use App\Models\User;
use App\Support\NotificationSounds;
use App\Support\SystemSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class UserPushNotificationService
{
    public function queue(User $user, string $title, string $body, array $data): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        foreach (PushDevice::query()->where('user_id', $user->id)->pluck('id') as $deviceId) {
            dispatch(new SendUserPushNotification(
                (int) $deviceId,
                $user->id,
                $title,
                $body,
                $data,
            ));
        }
    }

    public function send(PushDevice $device, string $title, string $body, array $data): void
    {
        $settings = $this->settings();
        $event = NotificationSounds::category($data['type'] ?? null);

        try {
            $response = Http::asJson()->withQueryParameters(['api_key' => $settings['secret_api_key']])
                ->connectTimeout(3)->timeout(10)->post('https://api.pushy.me/push', [
                    'to' => $device->token,
                    'time_to_live' => 300,
                    'data' => array_merge($data, [
                        'title' => $title,
                        'message' => $body,
                        'sound_url' => NotificationSounds::forEvent($event)['eats'] ?? null,
                    ]),
                    'notification' => ['title' => $title, 'body' => $body],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con el proveedor push.');
        }

        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException('El proveedor push no está disponible temporalmente.');
        }
        if ($response->json('code') === 'NO_RECIPIENTS'
            || in_array($device->token, $response->json('info.failed', []), true)) {
            $device->delete();

            return;
        }
        if (! $response->successful() || $response->json('success') !== true) {
            Log::warning('Pushy rechazó la notificación del cliente.', ['device_id' => $device->id]);
            throw new RuntimeException('Pushy rechazó la notificación.');
        }
    }

    private function isEnabled(): bool
    {
        $settings = $this->settings();

        return $settings['enabled'] && $settings['secret_api_key'] !== '';
    }

    /** @return array{enabled: bool, secret_api_key: string} */
    private function settings(): array
    {
        $values = SystemSettings::values();

        return [
            'enabled' => filter_var($values['PUSHY_EATS_ENABLED'] ?? config('services.pushy.fallback.eats_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'secret_api_key' => (string) ($values['PUSHY_EATS_SECRET_API_KEY'] ?? config('services.pushy.fallback.eats_secret_api_key', '')),
        ];
    }
}
