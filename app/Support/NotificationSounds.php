<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class NotificationSounds
{
    public const PLATFORMS = [
        'web' => 'App web',
        'eats' => 'APK Eats',
        'drivers' => 'APK Repartidores',
    ];

    public const EVENTS = [
        'message' => 'Mensajes',
        'purchase' => 'Compras',
        'assigned' => 'Pedidos asignados',
        'pool' => 'Pedidos disponibles (pool)',
    ];

    public const DIRECTORY = 'notification-sounds';

    public static function category(mixed $type): ?string
    {
        if (is_string($type) && str_starts_with($type, 'mensaje_')) {
            return 'message';
        }

        return match ($type) {
            'nuevo_pedido', 'actualizacion_pedido', 'pago_recibido', 'nueva_venta_pos' => 'purchase',
            'delivery_pedido_aceptado', 'delivery.order.assigned' => 'assigned',
            'delivery.pool.available' => 'pool',
            default => null,
        };
    }

    /** @return array<string, array<string, string|null>> */
    public static function catalog(?string $event = null): array
    {
        $events = $event === null ? array_keys(self::EVENTS) : [$event];
        $keys = [];
        foreach (array_keys(self::PLATFORMS) as $platform) {
            foreach ($events as $category) {
                $keys[$platform][$category] = self::key($platform, $category);
            }
        }

        $stored = Setting::query()->whereIn('key', Arr::flatten($keys))
            ->get(['key', 'value', 'is_encrypted'])->keyBy('key');

        return array_map(fn (array $categories): array => array_map(
            fn (string $key): ?string => self::url($stored->get($key)?->value),
            $categories,
        ), $keys);
    }

    /** @return array<string, string|null> */
    public static function forEvent(?string $event): array
    {
        if ($event === null) {
            return [];
        }

        return array_map(fn (array $categories): ?string => $categories[$event], self::catalog($event));
    }

    public static function replace(string $platform, string $event, ?string $filename): ?string
    {
        return DB::transaction(function () use ($platform, $event, $filename): ?string {
            $key = self::key($platform, $event);
            Setting::query()->firstOrCreate(['key' => $key], ['group' => 'notification_sounds']);
            $setting = Setting::query()->where('key', $key)->lockForUpdate()->firstOrFail();
            $previous = $setting->value;
            $setting->update(['value' => $filename]);

            return $previous;
        });
    }

    private static function key(string $platform, string $event): string
    {
        return "notification_sound.{$platform}.{$event}";
    }

    private static function url(?string $filename): ?string
    {
        return $filename === null ? null : route('api.notification-sounds.audio', ['filename' => $filename]);
    }
}
