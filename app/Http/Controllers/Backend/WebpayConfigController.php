<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Services\TenantCredentialsService;
use App\Services\WebpayService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class WebpayConfigController extends Controller implements HasMiddleware
{
    public function __construct(private TenantCredentialsService $credentials) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:admin.webpay-config.edit|admin.configuracion.edit', only: ['update']),
        ];
    }

    public function index()
    {
        $ownerId = Auth::user()->getOwnerId();
        $config = PaymentConfig::where('owner_id', $ownerId)->first();

        return Inertia::render('Backend/Pagos/WebpayConfig', [
            'savedIntegration' => $this->credentials->paymentOption('webpay', $ownerId),
            'config' => $config ? [
                'commerce_code' => $config->commerce_code,
                'api_key' => $config->api_key ? '••••••••••••••••' : null,
                'environment' => $config->environment,
                'is_active' => $config->is_active,
            ] : null,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'commerce_code' => 'required|string',
            'api_key' => 'nullable|string',
            'use_saved_integration' => 'sometimes|boolean',
            'environment' => 'required|in:integration,production',
            'is_active' => 'boolean',
        ]);

        $ownerId = Auth::user()->getOwnerId();

        if ($request->boolean('use_saved_integration')) {
            $validated['api_key'] = $this->credentials->paymentSecret('webpay', $ownerId);

            if ($validated['api_key'] === null) {
                return back()->withErrors(['api_key' => 'La integración guardada ya no está disponible.']);
            }
        }

        $config = PaymentConfig::firstOrNew(['owner_id' => $ownerId]);
        $config->commerce_code = $validated['commerce_code'];
        $config->environment = $validated['environment'];
        $config->is_active = $validated['is_active'] ?? true;

        if (! empty($validated['api_key'])) {
            $config->api_key = $validated['api_key'];
        } elseif (! $config->exists) {
            return back()->withErrors(['api_key' => 'La API Key es requerida al crear la configuración por primera vez.']);
        }

        $config->save();

        return back()->with('success', 'Configuración de Webpay guardada exitosamente.');
    }

    // @deprecated - unused method
    public function return(Request $request, WebpayService $webpay)
    {
        $token = $request->input('token_ws');

        if (! $token) {
            return redirect()->route('webpay.error')->with('error', 'Transacción cancelada o sin token.');
        }

        try {
            // Se asume que el store/owner se obtiene del contexto u otra forma si es pago a terceros
            $response = $webpay->confirmTransaction($token, Auth::id());

            if (isset($response['status']) && $response['status'] === 'AUTHORIZED') {
                return redirect()->route('dashboard')->with('success', 'Pago realizado con éxito.');
            } else {
                return redirect()->route('webpay.error')->with('error', 'El pago fue rechazado.');
            }
        } catch (\Exception $e) {
            return redirect()->route('webpay.error')->with('error', 'Hubo un error al confirmar el pago: '.$e->getMessage());
        }
    }

    public function error()
    {
        return Inertia::render('Backend/Pagos/WebpayError');
    }
}
