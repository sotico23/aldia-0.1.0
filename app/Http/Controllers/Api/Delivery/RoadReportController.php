<?php

namespace App\Http\Controllers\Api\Delivery;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RoadReportController extends Controller
{
    private const CACHE_KEY = 'delivery:road-reports:v1';

    public function index(Request $request): JsonResponse
    {
        $lat = (float) $request->query('lat', 0);
        $lng = (float) $request->query('lng', 0);

        $reports = collect(Cache::get(self::CACHE_KEY, []))
            ->filter(function (array $report) use ($lat, $lng): bool {
                if ($report['expires_at'] <= now()->toISOString()) {
                    return false;
                }

                if ($lat === 0 && $lng === 0) {
                    return true;
                }

                $distance = sin(deg2rad($report['lat'] - $lat) / 2) ** 2
                    + cos(deg2rad($lat)) * cos(deg2rad($report['lat']))
                    * sin(deg2rad($report['lng'] - $lng) / 2) ** 2;

                return 6371 * 2 * asin(sqrt(min(1, $distance))) <= 20;
            })->values()->all();

        return response()->json(['reports' => $reports]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'max:50'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        $report = [
            'id' => (string) Str::uuid(),
            'type' => $validated['type'],
            'lat' => (float) $validated['lat'],
            'lng' => (float) $validated['lng'],
            'descripcion' => $validated['descripcion'] ?? null,
            'user_id' => $request->user()?->id,
            'expires_at' => now()->addHour()->toISOString(),
        ];

        Cache::lock(self::CACHE_KEY.':lock', 10)->block(3, function () use ($report): void {
            $reports = collect(Cache::get(self::CACHE_KEY, []))
                ->filter(fn (array $item): bool => $item['expires_at'] > now()->toISOString())
                ->take(-1999)->push($report)->values()->all();
            Cache::put(self::CACHE_KEY, $reports, now()->addHour());
        });

        return response()->json(['report' => $report], 201);
    }
}
