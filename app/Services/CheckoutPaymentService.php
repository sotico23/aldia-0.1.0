<?php

namespace App\Services;

use App\Enums\Currency;
use App\Models\PaymentConfig;
use App\Models\PaymentSession;
use App\Models\Pedido;
use App\Models\WebpayTransaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Inicia cobros online para pedidos creados desde la API de la APK.
 *
 * Reutiliza la configuración por tenant de payment_configs y devuelve la URL
 * a la que la app debe redirigir al comprador. La confirmación final la hacen
 * los controllers de retorno y los webhooks ya existentes.
 */
class CheckoutPaymentService
{
    public function __construct(private readonly WebpayService $webpayService) {}

    /** @return array{payment_id: string, redirect_url: string, status: string} */
    public function initiate(Pedido $pedido, string $gateway): array
    {
        return match ($gateway) {
            'mercadopago' => $this->mercadoPago($pedido),
            'paypal' => $this->paypal($pedido),
            'webpay' => $this->webpay($pedido),
            default => throw new \InvalidArgumentException("Gateway no soportado: {$gateway}"),
        };
    }

    private function ownerId(Pedido $pedido): int
    {
        return (int) ($pedido->owner_id ?: $pedido->user_id);
    }

    private function currency(Pedido $pedido): string
    {
        return strtoupper((string) ($pedido->currency ?? Currency::default()));
    }

    private function returnUrl(string $gateway, Pedido $pedido, string $status): string
    {
        return route('api.marketplace.payment.return', [
            'gateway' => $gateway,
            'pedido' => $pedido->id,
            'status' => $status,
        ]);
    }

    /** @return array{payment_id: string, redirect_url: string, status: string} */
    private function mercadoPago(Pedido $pedido): array
    {
        $config = PaymentConfig::resolveForOwner($this->ownerId($pedido));

        if (! $config?->mercadopago_active || ! filled($config->mercadopago_access_token)) {
            throw new \RuntimeException('Mercado Pago no está disponible para esta tienda.');
        }

        $response = Http::timeout(15)
            ->connectTimeout(5)
            ->withToken($config->mercadopago_access_token)
            ->post('https://api.mercadopago.com/checkout/preferences', [
                'items' => [[
                    'title' => "Pedido #{$pedido->numero_pedido}",
                    'quantity' => 1,
                    'unit_price' => (float) $pedido->total,
                    'currency_id' => $this->currency($pedido),
                ]],
                'payer' => [
                    'name' => $pedido->nombre_cliente,
                    'email' => $pedido->cliente?->email ?? 'correo@cliente.cl',
                ],
                'back_urls' => [
                    'success' => $this->returnUrl('mercadopago', $pedido, 'approved'),
                    'failure' => $this->returnUrl('mercadopago', $pedido, 'rejected'),
                    'pending' => $this->returnUrl('mercadopago', $pedido, 'pending'),
                ],
                'auto_return' => 'approved',
                'external_reference' => (string) $pedido->numero_pedido,
            ]);

        $response->throw();
        $preference = $response->json();

        $pedido->update([
            'payment_id' => $preference['id'],
            'payment_status' => 'created',
        ]);

        return [
            'payment_id' => (string) $preference['id'],
            'redirect_url' => $config->mercadopago_mode === 'sandbox'
                ? $preference['sandbox_init_point']
                : $preference['init_point'],
            'status' => 'created',
        ];
    }

    /** @return array{payment_id: string, redirect_url: string, status: string} */
    private function paypal(Pedido $pedido): array
    {
        $config = PaymentConfig::resolveForOwner($this->ownerId($pedido));

        if (! $config?->paypal_active || ! filled($config->paypal_client_id) || ! filled($config->paypal_client_secret)) {
            throw new \RuntimeException('PayPal no está disponible para esta tienda.');
        }

        $baseUrl = $config->paypal_mode === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';

        $tokenResponse = Http::timeout(15)
            ->connectTimeout(5)
            ->asForm()
            ->withBasicAuth($config->paypal_client_id, $config->paypal_client_secret)
            ->post("{$baseUrl}/v1/oauth2/token", ['grant_type' => 'client_credentials']);
        $tokenResponse->throw();

        $currency = $this->currency($pedido);
        $isClp = $currency === Currency::CLP->value;
        $amount = $isClp
            ? round((float) $pedido->total * (float) config('services.currency.clp_to_usd_rate', 0.0011), 2)
            : (float) $pedido->total;
        $paypalCurrency = $isClp ? 'USD' : $currency;

        $orderResponse = Http::timeout(15)
            ->connectTimeout(5)
            ->withToken($tokenResponse->json('access_token'))
            ->post("{$baseUrl}/v2/checkout/orders", [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $pedido->numero_pedido,
                    'custom_id' => (string) $pedido->numero_pedido,
                    'description' => "Pedido #{$pedido->numero_pedido}",
                    'amount' => [
                        'currency_code' => $paypalCurrency,
                        'value' => number_format($amount, 2, '.', ''),
                    ],
                ]],
                'application_context' => [
                    'brand_name' => config('app.name', 'Marketplace'),
                    'return_url' => $this->returnUrl('paypal', $pedido, 'approved'),
                    'cancel_url' => $this->returnUrl('paypal', $pedido, 'cancelled'),
                    'user_action' => 'PAY_NOW',
                ],
            ]);
        $orderResponse->throw();

        $order = $orderResponse->json();
        $approveUrl = collect($order['links'] ?? [])->firstWhere('rel', 'approve');

        if (! $approveUrl) {
            throw new \RuntimeException('PayPal no devolvió una URL de aprobación.');
        }

        $pedido->update([
            'payment_id' => $order['id'],
            'payment_status' => 'created',
        ]);

        return [
            'payment_id' => (string) $order['id'],
            'redirect_url' => $approveUrl['href'],
            'status' => 'created',
        ];
    }

    /** @return array{payment_id: string, redirect_url: string, status: string} */
    private function webpay(Pedido $pedido): array
    {
        $buyOrder = 'API-'.$pedido->id.'-'.Str::random(8);

        $response = $this->webpayService->createTransaction(
            $buyOrder,
            'api-'.$pedido->id,
            (float) $pedido->total,
            route('webpay.callback', ['api' => 1, 'pedido' => $pedido->id]),
            $this->ownerId($pedido)
        );

        $token = $response->getToken();
        $ownerId = $this->ownerId($pedido);

        WebpayTransaction::create([
            'owner_id' => $ownerId,
            'token' => $token,
            'amount' => (float) $pedido->total,
            'status' => 'pending',
            'buy_order' => $buyOrder,
        ]);

        PaymentSession::create([
            'token' => $token,
            'buy_order' => $buyOrder,
            'business_id' => $ownerId,
            'status' => 'pending',
            'gateway' => 'webpay',
            'amount' => (float) $pedido->total,
            'metadata' => ['pedido_id' => $pedido->id, 'api' => true],
            'expires_at' => now()->addHours(2),
        ]);

        $pedido->update(['payment_status' => 'created']);

        return [
            'payment_id' => (string) $token,
            'redirect_url' => $response->getUrl(),
            'status' => 'created',
        ];
    }
}
