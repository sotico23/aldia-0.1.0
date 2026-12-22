<?php

namespace App\Jobs;

use App\Models\PushDevice;
use App\Services\ApiTokenService;
use App\Services\UserPushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendUserPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $deviceId,
        public int $userId,
        public string $title,
        public string $body,
        public array $data,
    ) {
        $this->afterCommit();
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(UserPushNotificationService $push, ApiTokenService $tokens): void
    {
        $device = PushDevice::with('accessToken')->find($this->deviceId);
        if (! $device || (int) $device->user_id !== $this->userId || ! $device->accessToken
            || $tokens->isExpired($device->accessToken)) {
            return;
        }

        $push->send($device, $this->title, $this->body, $this->data);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('No se pudo entregar la notificación push al cliente.', ['device_id' => $this->deviceId]);
    }
}
