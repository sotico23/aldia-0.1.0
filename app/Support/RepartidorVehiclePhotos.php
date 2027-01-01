<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class RepartidorVehiclePhotos
{
    public const MAX = 5;

    /**
     * @param  array<int, mixed>  $files
     * @return list<string>
     */
    public static function store(array $files, int $ownerId): array
    {
        $paths = [];

        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $paths[] = $file->store('repartidores/'.$ownerId.'/vehiculo', 'public');
            }
        }

        return $paths;
    }

    /**
     * @param  array<int, mixed>  $paths
     */
    public static function delete(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /**
     * @param  array<int, mixed>|null  $paths
     * @return list<string>
     */
    public static function urls(?array $paths): array
    {
        return collect($paths ?? [])
            ->filter(fn (mixed $path): bool => is_string($path) && $path !== '')
            ->map(fn (string $path): string => self::url($path))
            ->values()
            ->all();
    }

    public static function url(string $path): string
    {
        return url(Storage::disk('public')->url($path));
    }
}
