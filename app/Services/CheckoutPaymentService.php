<?php

namespace App\Services;

use App\Enums\Currency;
use App\Events\PaymentSuccessful;
use App\Models\PaymentConfig;
use App\Models\PaymentSession;
use App\Models\Pedido;
use App\Models\Transaction;
use App\Models\WebpayTransaction;
use App\Scopes\OwnerScope;
use App\Traits\ConfirmsAppointmentFromPedido;
use App\Traits\ErpSyncTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
    use ConfirmsAppointmentFromPedido;
    use ErpSyncTrait;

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
        $configuredBase = config('services.mobile.payment_return_base_url');
        $base = filled($configuredBase)
            ? rtrim((string) $configuredBase, '/')
            : $this->requestBaseUrl();

        $path = route('api.marketplace.payment.return', [], false);

        return $base.$path.'?'.http_build_query([
            'gateway' => $gateway,
            'pedido' => $pedido->id,
            'status' => $status,
        ]);
    }

    /**
     * APP_URL puede apuntar a otro dominio distinto al que usa la APK. Las
     * pasarelas deben volver al host real de la petición (redcliente.cl).
     */
    private function requestBaseUrl(): string
    {
        $scheme = app()->isProduction() || request()->isSecure()
            ? 'https'
            : (request()->getScheme() ?: 'http');

        return $scheme.'://'.request()->getHost();
    }

    private function absoluteRoute(string $name, array $parameters = []): string
    {
        $configuredBase = config('services.mobile.payment_return_base_url');
        $base = filled($configuredBase)
            ? rtrim((string) $configuredBase, '/')
            : $this->requestBaseUrl();

        return $base.route($name, $parameters, false);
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
            $this->absoluteRoute('webpay.callback', ['api' => 1, 'pedido' => $pedido->id]),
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

    /**
     * Captura una orden aprobada por PayPal desde el retorno de la API de la APK.
     * El webhook solo avisa de capturas ya realizadas: sin esta llamada el cobro
     * queda en APPROVED y el pedido nunca pasa a completed.
     *
     * @return array{success: bool, message?: string, already_processed?: bool}
     */
    public function capturePaypal(Pedido $pedido, ?string $paypalOrderId = null): array
    {
        $paypalOrderId ??= $pedido->payment_id;

        if (! $paypalOrderId) {
            return ['success' => false, 'message' => 'No se recibió la orden de PayPal.'];
        }

        $config = PaymentConfig::resolveForOwner($this->ownerId($pedido));
        if (! $config?->paypal_active || ! filled($config->paypal_client_id) || ! filled($config->paypal_client_secret)) {
            return ['success' => false, 'message' => 'PayPal no está disponible para esta tienda.'];
        }

        $baseUrl = $config->paypal_mode === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';

        try {
            $tokenResponse = Http::timeout(15)
                ->connectTimeout(5)
                ->asForm()
                ->withBasicAuth($config->paypal_client_id, $config->paypal_client_secret)
                ->post("{$baseUrl}/v1/oauth2/token", ['grant_type' => 'client_credentials']);
            $tokenResponse->throw();

            $response = Http::timeout(30)
                ->connectTimeout(5)
                ->withToken($tokenResponse->json('access_token'))
                ->withBody('{}', 'application/json')
                ->post("{$baseUrl}/v2/checkout/orders/{$paypalOrderId}/capture");

            if ($response->failed()) {
                Log::error('PayPal API: capture failed', [
                    'pedido_id' => $pedido->id,
                    'order_id' => $paypalOrderId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['success' => false, 'message' => 'PayPal rechazó la captura del pago.'];
            }

            $capture = $response->json();
            if (($capture['status'] ?? '') !== 'COMPLETED') {
                $pedido->update([
                    'payment_status' => strtolower((string) ($capture['status'] ?? 'failed')),
                    'payment_data' => $capture,
                ]);

                return [
                    'success' => false,
                    'message' => 'El pago no fue completado. Estado: '.($capture['status'] ?? 'desconocido'),
                ];
            }

            $alreadyProcessed = false;
            $captureId = $capture['purchase_units'][0]['payments']['captures'][0]['id'] ?? $paypalOrderId;

            DB::transaction(function () use ($pedido, $capture, $paypalOrderId, $captureId, &$alreadyProcessed) {
                $locked = Pedido::withoutGlobalScope(OwnerScope::class)
                    ->whereKey($pedido->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->payment_status === 'completed') {
                    $alreadyProcessed = true;

                    return;
                }

                $locked->update([
                    'payment_status' => 'completed',
                    'estado' => 'confirmado',
                    'payment_id' => $captureId,
                    'payment_data' => $capture,
                    'fecha_confirmacion' => now(),
                ]);

                $transaction = $this->recordPaypalTransaction($locked, $capture, $paypalOrderId, $captureId);

                $this->syncPedidoToErp($locked);
                $this->confirmAppointmentFromPedido($locked);

                event(new PaymentSuccessful($transaction));
            });

            return ['success' => true, 'already_processed' => $alreadyProcessed];
        } catch (\Exception $e) {
            Log::error('PayPal API: exception during capture', [
                'pedido_id' => $pedido->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => 'No se pudo completar el pago con PayPal.'];
        }
    }

    private function recordPaypalTransaction(
        Pedido $pedido,
        array $capture,
        string $paypalOrderId,
        string $captureId,
    ): Transaction {
        $captureData = $capture['purchase_units'][0]['payments']['captures'][0] ?? [];
        $usdAmount = (float) ($captureData['amount']['value'] ?? $pedido->total);
        $breakdown = $captureData['seller_receivable_breakdown'] ?? [];
        $usdFee = (float) ($breakdown['paypal_fee']['value'] ?? 0);
        $usdNet = (float) ($breakdown['net_amount']['value'] ?? $usdAmount);
        $currency = $this->currency($pedido);
        $rate = (float) config('services.currency.clp_to_usd_rate', 0.0011);
        $isClp = $currency === Currency::CLP->value;

        return Transaction::firstOrCreate(
            [
                'gateway' => 'paypal',
                'gateway_transaction_id' => $captureId,
            ],
            [
                'business_id' => $pedido->owner_id ?? $pedido->business_id,
                'pedido_id' => $pedido->id,
                'user_id' => $pedido->cliente_id,
                'type' => 'customer_payment',
                'status' => 'approved',
                'currency' => $currency,
                'amount' => $isClp ? (float) $pedido->total : $usdAmount,
                'fee' => $isClp ? round($usdFee / $rate, 2) : $usdFee,
                'net_amount' => $isClp ? round($usdNet / $rate, 2) : $usdNet,
                'metadata' => [
                    'numero_pedido' => $pedido->numero_pedido,
                    'paypal_order_id' => $paypalOrderId,
                    'exchange_rate' => $isClp ? $rate : 1.0,
                    'usd_amount' => $usdAmount,
                    'usd_fee' => $usdFee,
                    'usd_net_amount' => $usdNet,
                ],
                'processed_at' => now(),
            ]
        );
    }
}
