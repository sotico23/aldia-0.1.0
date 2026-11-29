<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ShopAuthSettings;
use Illuminate\Http\JsonResponse;

class ShopBootstrapController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(ShopAuthSettings::publicConfig())
            ->header('Cache-Control', 'public, max-age=30');
    }
}
