<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Events\PaymentSuccessful;
use App\Models\PaymentConfig;
use App\Models\PaymentSession;
use App\Models\Pedido;
use App\Models\Transaction;
use App\Models\WebpayTransaction;
use App\Traits\ConfirmsAppointmentFromPedido;
use App\Traits\ErpSyncTrait;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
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

    private function returnUrl(string $gateway, Pedido $pedido, string $status, string $nonce): string
    {
        $configuredBase = config('services.mobile.payment_return_base_url');
        $base = filled($configuredBase)
            ? rtrim((string) $configuredBase, '/')
            : $this->requestBaseUrl();

        $path = route('api.marketplace.payment.return', [], false);

        $state = Crypt::encryptString(json_encode([
            'purpose' => 'marketplace-payment-return',
            'gateway' => $gateway,
            'order_id' => $pedido->id,
            'owner_id' => $this->ownerId($pedido),
            'status' => $status,
            'nonce' => $nonce,
            'expires_at' => now()->addHours(6)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return $base.$path.'?'.http_build_query(['state' => $state]);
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

        $nonce = Str::random(64);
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
                    'success' => $this->returnUrl('mercadopago', $pedido, 'approved', $nonce),
                    'failure' => $this->returnUrl('mercadopago', $pedido, 'rejected', $nonce),
                    'pending' => $this->returnUrl('mercadopago', $pedido, 'pending', $nonce),
                ],
                'auto_return' => 'approved',
                'external_reference' => (string) $pedido->numero_pedido,
            ]);

        $response->throw();
        $preference = $response->json();

        $pedido->forceFill([
            'payment_id' => $preference['id'],
            'payment_status' => 'created',
            'marketplace_return_nonce_hash' => hash('sha256', $nonce),
        ])->save();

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

        $nonce = Str::random(64);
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
                    'return_url' => $this->returnUrl('paypal', $pedido, 'approved', $nonce),
                    'cancel_url' => $this->returnUrl('paypal', $pedido, 'cancelled', $nonce),
                    'user_action' => 'PAY_NOW',
                ],
            ]);
        $orderResponse->throw();

        $order = $orderResponse->json();
        $approveUrl = collect($order['links'] ?? [])->firstWhere('rel', 'approve');

        if (! $approveUrl) {
            throw new \RuntimeException('PayPal no devolvió una URL de aprobación.');
        }

        $pedido->forceFill([
            'payment_id' => $order['id'],
            'payment_status' => 'created',
            'marketplace_return_nonce_hash' => hash('sha256', $nonce),
        ])->save();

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

        $pedido->forceFill([
            'payment_status' => 'created',
            'marketplace_return_nonce_hash' => null,
        ])->save();

        return [
            'payment_id' => (string) $token,
            'redirect_url' => $response->getUrl(),
            'status' => 'created',
        ];
    }

    /** @return array{gateway: string, pedido: int, status: string, message: ?string} */
    public function completeReturn(string $token, ?string $paypalToken): array
    {
        try {
            $state = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(403);
        }

        abort_unless(
            ($state['purpose'] ?? null) === 'marketplace-payment-return'
                && $state['expires_at'] > now()->timestamp,
            403
        );

        return DB::transaction(function () use ($state, $paypalToken): array {
            $pedido = Pedido::query()
                ->whereKey($state['order_id'])
                ->where(fn ($query) => $query->where('owner_id', $state['owner_id'])
                    ->orWhere(fn ($legacy) => $legacy->whereNull('owner_id')->where('user_id', $state['owner_id'])))
                ->where('marketplace_return_nonce_hash', hash('sha256', $state['nonce']))
                ->lockForUpdate()
                ->first();

            abort_unless($pedido, 403);

            $status = $state['status'];
            $message = null;
            $gateway = $state['gateway'];

            if ($gateway === 'paypal' && $status === 'approved') {
                if ($pedido->payment_status !== PaymentStatus::Completed) {
                    abort_unless($paypalToken !== null && $paypalToken === $pedido->payment_id, 403);

                    $result = $this->capturePaypal($pedido);

                    if (! $result['success']) {
                        $status = 'error';
                        $message = $result['message'] ?? 'No se pudo capturar el pago.';
                    }
                }
            } elseif (in_array($status, ['cancelled', 'rejected'], true) && $pedido->payment_status !== PaymentStatus::Completed) {
                $pedido->payment_status = $status === 'cancelled' ? 'cancelled' : 'failed';
            }

            $pedido->forceFill(['marketplace_return_nonce_hash' => null])->save();

            return ['gateway' => $gateway, 'pedido' => $pedido->id, 'status' => $status, 'message' => $message];
        });
    }

    /**
     * Captura una orden aprobada por PayPal desde el retorno de la API de la APK.
     * El webhook solo avisa de capturas ya realizadas: sin esta llamada el cobro
     * queda en APPROVED y el pedido nunca pasa a completed.
     *
     * @return array{success: bool, message?: string}
     */
    private function capturePaypal(Pedido $pedido): array
    {
        $paypalOrderId = $pedido->payment_id;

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
                ->withHeaders(['PayPal-Request-Id' => substr(hash('sha256', 'marketplace-capture-'.$paypalOrderId), 0, 32)])
                ->withBody('{}', 'application/json')
                ->post("{$baseUrl}/v2/checkout/orders/{$paypalOrderId}/capture");

            if ($response->failed()) {
                Log::error('PayPal API: capture failed', [
                    'pedido_id' => $pedido->id,
                    'order_id' => $paypalOrderId,
                    'status' => $response->status(),
                ]);

                return ['success' => false, 'message' => 'PayPal rechazó la captura del pago.'];
            }

            $capture = $response->json();
            if (($capture['status'] ?? '') !== 'COMPLETED') {
                $pedido->update([
                    'payment_status' => PaymentStatus::tryFrom(strtolower((string) ($capture['status'] ?? ''))) ?? PaymentStatus::Failed,
                    'payment_data' => $capture,
                ]);

                return [
                    'success' => false,
                    'message' => 'El pago no fue completado. Estado: '.($capture['status'] ?? 'desconocido'),
                ];
            }

            $captureId = $capture['purchase_units'][0]['payments']['captures'][0]['id'] ?? $paypalOrderId;

            DB::transaction(function () use ($pedido, $capture, $paypalOrderId, $captureId): void {
                $pedido->update([
                    'payment_status' => 'completed',
                    'estado' => 'confirmado',
                    'payment_id' => $captureId,
                    'payment_data' => $capture,
                    'fecha_confirmacion' => now(),
                ]);

                $transaction = $this->recordPaypalTransaction($pedido, $capture, $paypalOrderId, $captureId);

                $this->syncPedidoToErp($pedido);
                $this->confirmAppointmentFromPedido($pedido);

                event(new PaymentSuccessful($transaction));
            });

            return ['success' => true];
        } catch (\Exception $e) {
            Log::error('PayPal API: exception during capture', [
                'pedido_id' => $pedido->id,
                'exception_type' => $e::class,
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
