<?php

namespace App\Support;

use App\Models\Setting;

class ApkBranding
{
    public const APPS = [
        'drivers' => 'RedCliente Repartidores',
        'eats' => 'RedClienteShop',
        'erp' => 'RedCliente ERP',
    ];

    public static function all(): array
    {
        $stored = Setting::query()->where('key', 'apk.branding')->value('value');
        $branding = json_decode($stored ?? '{}', true) ?: [];
        $result = [];
        foreach (self::APPS as $app => $name) {
            $result[$app] = array_replace([
                'name' => $name,
                'icon_url' => null,
                'footer' => $app === 'drivers' ? 'Al Día ERP • Repartos y logística' : null,
            ], $branding[$app] ?? []);
        }

        return $result;
    }

    public static function save(array $branding): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'apk.branding'],
            ['value' => json_encode($branding, JSON_THROW_ON_ERROR), 'group' => 'apk', 'is_encrypted' => false],
        );
    }
}