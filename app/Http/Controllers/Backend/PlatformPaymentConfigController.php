<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Services\PaymentGatewayResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PlatformPaymentConfigController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:admin.configuracion.edit', only: ['update']),
        ];
    }

    public function index()
    {
        $config = PaymentConfig::where('owner_id', Auth::user()->getOwnerId())->first();

        return Inertia::render('Backend/Pagos/PlatformPaymentConfig', [
            'config' => [
                'use_platform_config' => (bool) ($config?->use_platform_config ?? false),
                'platform_gateways' => $config?->platform_gateways,
                'platform_default_gateway' => $config?->platform_default_gateway,
            ],
            'gateways' => $this->platformGateways(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'use_platform_config' => 'required|boolean',
            'platform_gateways' => 'sometimes|array',
            'platform_gateways.*' => 'required|string|distinct|in:paypal,mercadopago,webpay',
            'platform_default_gateway' => 'nullable|in:paypal,mercadopago,webpay',
        ]);

        if (array_key_exists('platform_gateways', $validated)) {
            if ($validated['use_platform_config'] && count($validated['platform_gateways']) === 0) {
                throw ValidationException::withMessages(['platform_gateways' => 'Selecciona al menos un método de pago.']);
            }
            $available = $this->platformGateways();
            foreach ($validated['platform_gateways'] as $gateway) {
                if (! $available[$gateway]['available']) {
                    throw ValidationException::withMessages(['platform_gateways' => 'Solo puedes seleccionar métodos activos y configurados por el Master.']);
                }
            }
            if (count($validated['platform_gateways']) > 0 && ! in_array($validated['platform_default_gateway'] ?? null, $validated['platform_gateways'], true)) {
                throw ValidationException::withMessages(['platform_default_gateway' => 'El método predeterminado debe estar seleccionado.']);
            }
        }

        $config = PaymentConfig::firstOrNew(['owner_id' => Auth::user()->getOwnerId()]);

        if (! $config->exists) {
            $config->commerce_code = 'PRESET';
            $config->api_key = 'PRESET';
            $config->is_active = false;
        }

        $config->use_platform_config = $validated['use_platform_config'];
        if (array_key_exists('platform_gateways', $validated)) {
            $config->platform_gateways = $validated['platform_gateways'];
            $config->platform_default_gateway = $validated['platform_default_gateway'] ?? null;
        }
        $config->save();

        $status = $validated['use_platform_config']
            ? 'activada' : 'desactivada';

        return back()->with('success', "Plataforma de pago principal {$status} exitosamente.");
    }

    /** @return array<string, array{active: bool, configured: bool, available: bool}> */
    private function platformGateways(): array
    {
        $master = User::withoutGlobalScope(OwnerScope::class)->role('Master', 'web')->first();
        $config = $master ? PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $master->id)->first() : null;

        $states = app(PaymentGatewayResolver::class)->states($config);
        if ($config?->platform_gateways !== null) {
            foreach ($states as $gateway => &$state) {
                $state['available'] = $state['available'] && in_array($gateway, $config->platform_gateways, true);
            }
        }

        return $states;
    }
}
