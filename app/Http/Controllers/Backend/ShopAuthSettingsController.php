<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\ShopAuthSettingsRequest;
use App\Support\ApkBranding;
use App\Support\ShopAuthSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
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
            'branding' => ApkBranding::all(),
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

    public function updateBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app' => ['required', Rule::in(array_keys(ApkBranding::APPS))],
            'name' => ['required', 'string', 'max:32'],
            'footer' => ['nullable', 'string', 'max:160'],
            'icon' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'dimensions:min_width=192,min_height=192,ratio=1,max_width=2048,max_height=2048', 'max:2048'],
        ]);

        $branding = ApkBranding::all();
        $app = $data['app'];
        $branding[$app]['name'] = $data['name'];
        if ($app === 'drivers' && array_key_exists('footer', $data)) {
            $branding[$app]['footer'] = $data['footer'] ?? '';
        }

        if ($request->hasFile('icon')) {
            $path = $request->file('icon')->store('branding/apk/'.$app, 'public');
            abort_unless($path, 500, 'No se pudo guardar el icono.');
            $branding[$app]['icon_url'] = url(Storage::disk('public')->url($path));
        }

        ApkBranding::save($branding);

        return back()->with('success', 'Identidad de la APK guardada.');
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
