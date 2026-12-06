<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Services\PaymentGatewayResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MasterPaymentGatewayController extends Controller
{
    public function index(PaymentGatewayResolver $resolver): Response
    {
        $config = $this->masterConfig();
        $states = $resolver->states($config);

        return Inertia::render('Backend/Pagos/MasterGateways', [
            'gateways' => $states,
            'selection' => $config?->platform_gateways ?? array_keys(array_filter($states, fn (array $state): bool => $state['available'])),
            'defaultGateway' => $config?->platform_default_gateway,
            'captureMode' => $config?->payment_capture_mode ?? 'single',
            'captureDefault' => $config?->payment_default_gateway ?? null,
        ]);
    }

    public function update(Request $request, PaymentGatewayResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'gateways' => ['required', 'array', 'min:1'],
            'gateways.*' => ['required', 'string', 'distinct', 'in:paypal,mercadopago,webpay'],
            'default_gateway' => ['required', 'string', 'in:paypal,mercadopago,webpay'],
        ]);
        $config = $this->masterConfig();
        $states = $resolver->states($config);

        foreach ($data['gateways'] as $gateway) {
            if (! $states[$gateway]['available']) {
                throw ValidationException::withMessages(['gateways' => 'Solo puedes elegir pasarelas activas y configuradas.']);
            }
        }
        if (! in_array($data['default_gateway'], $data['gateways'], true)) {
            throw ValidationException::withMessages(['default_gateway' => 'El método predeterminado debe estar seleccionado.']);
        }

        $config->update([
            'platform_gateways' => $data['gateways'],
            'platform_default_gateway' => $data['default_gateway'],
        ]);

        return back()->with('success', 'Métodos de pago actualizados.');
    }

    private function masterConfig(): ?PaymentConfig
    {
        $master = User::withoutGlobalScope(OwnerScope::class)->role('Master', 'web')->first();

        return $master ? PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $master->id)->first() : null;
    }
}
