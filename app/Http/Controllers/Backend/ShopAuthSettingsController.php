<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\ShopAuthSettingsRequest;
use App\Support\ShopAuthSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ShopAuthSettingsController extends Controller
{
    public function index(): Response
    {
        $values = ShopAuthSettings::values();
        $providers = [];
        foreach (ShopAuthSettings::PROVIDERS as $provider) {
            $values[$provider.'_client_id'] = config("services.{$provider}.client_id") ?? '';
            $values[$provider.'_redirect_uri'] = config("services.{$provider}.redirect") ?? '';
            unset($values[$provider.'_client_secret']);
            $providers[$provider] = [
                'hasSecret' => filled(config("services.{$provider}.client_secret")),
                'callback' => url('/auth/'.$provider.'/callback'),
            ];
        }

        return Inertia::render('Backend/ConfiguracionWeb/ShopAuth', [
            'settings' => $values,
            'providers' => $providers,
            'bootstrap' => ShopAuthSettings::publicConfig(),
        ]);
    }

    public function update(ShopAuthSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        foreach (array_keys(ShopAuthSettings::defaults()) as $key) {
            $default = ShopAuthSettings::defaults()[$key];
            if (array_key_exists($key, $data) && $data[$key] !== null && is_scalar($default)) {
                settype($data[$key], gettype($default));
            }
        }
        ShopAuthSettings::save($data, (int) $request->user()->id);
        ShopAuthSettings::applyOAuth();

        return back()->with('success', 'Configuración guardada.');
    }

    public function check(): JsonResponse
    {
        $values = ShopAuthSettings::values();
        $result = [];
        foreach (ShopAuthSettings::PROVIDERS as $provider) {
            $result[$provider] = [
                'enabled' => ShopAuthSettings::enabled($provider, $values),
                'complete' => ShopAuthSettings::configured($provider),
                'callback' => config("services.{$provider}.redirect"),
                'callback_matches' => config("services.{$provider}.redirect") === url('/auth/'.$provider.'/callback'),
            ];
        }

        return response()->json($result);
    }
}
