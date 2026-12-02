<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Models\SubscriptionPaymentAttempt;
use App\Scopes\OwnerScope;
use App\Services\PaymentGatewayResolver;
use App\Services\SubscriptionPaymentService;
use App\Services\WebpayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionCheckoutController extends Controller
{
    public function start(Request $request, SubscriptionPaymentService $service, WebpayService $webpay, PaymentGatewayResolver $resolver): Response
    {
        $data = $request->validate([
            'plan' => ['required', 'integer', 'min:0'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'gateway' => ['required', 'in:mercadopago,paypal,webpay'],
        ]);
        $attempt = $service->createAttempt($request->user(), $data['plan'], $data['fingerprint'], $data['gateway']);
        $config = PaymentConfig::withoutGlobalScope(OwnerScope::class)->findOrFail($attempt->payment_config_id);

        try {
            $capture = $resolver->captureStates($config);
            if (! in_array($data['gateway'], $capture['available'], true)) {
                throw new \DomainException('La pasarela seleccionada no está disponible para captación.');
            }
            if ($capture['mode'] === 'single' && $data['gateway'] !== $capture['default']) {
                throw new \DomainException('El modo de captación está configurado en método único. Usa la pasarela predeterminada.');
            }

            return match ($attempt->gateway) {
                'mercadopago' => $this->startMercadoPago($attempt, $config),
                'paypal' => $attempt->provider_order_id
                    ? $this->resumePayPal($attempt, $config, $service)
                    : $this->startPayPal($attempt, $config),
                'webpay' => $this->startWebpay($request, $attempt, $config, $webpay),
            };
        } catch (\Throwable $exception) {
            if ($attempt->status === 'pending' && ! $attempt->provider_order_id) {
                $attempt->update(['status' => 'failed']);
            }
            Log::warning('No se pudo iniciar el pago de plan', [
                'attempt' => $attempt->reference,
                'gateway' => $attempt->gateway,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('planes.index')->withErrors([
                'plan' => $exception instanceof \DomainException
                    ? $exception->getMessage()
                    : 'No fue posible iniciar el pago. Intenta nuevamente más tarde.',
            ]);
        }
    }

    public function webpayRedirect(Request $request, string $reference): Response
    {
        $attempt = SubscriptionPaymentAttempt::where('reference', $reference)->where('gateway', 'webpay')->firstOrFail();
        abort_unless($attempt->business_id === $request->user()->getOwnerId(), 403);

        $url = $request->session()->pull("webpay_redirect_{$attempt->reference}");
        if (! is_string($url) || ! $attempt->provider_order_id || $attempt->status !== 'pending') {
            return redirect()->route('planes.index')->withErrors(['plan' => 'La sesión de pago en Webpay expiró. Intenta nuevamente.']);
        }

        return response()->view('webpay.redirect', [
            'url' => $url,
            'token' => $attempt->provider_order_id,
        ]);
    }

    public function cancel(Request $request, string $reference): RedirectResponse
    {
        $attempt = SubscriptionPaymentAttempt::where('reference', $reference)->firstOrFail();
        abort_unless($attempt->business_id === $request->user()->getOwnerId(), 403);

        SubscriptionPaymentAttempt::whereKey($attempt->id)->where('status', 'pending')->update(['status' => 'cancelled']);

        return redirect()->route('planes.index')->with('success', 'El pago fue cancelado. Puedes intentarlo nuevamente.');
    }

    public function return(Request $request, string $reference, SubscriptionPaymentService $service, WebpayService $webpay): RedirectResponse
    {
        $attempt = SubscriptionPaymentAttempt::where('reference', $reference)->firstOrFail();
        abort_unless($attempt->business_id === $request->user()->getOwnerId(), 403);
        $config = PaymentConfig::withoutGlobalScope(OwnerScope::class)->findOrFail($attempt->payment_config_id);

        return match ($attempt->gateway) {
            'mercadopago' => $this->returnMercadoPago($request, $attempt, $config, $service),
            'paypal' => $this->returnPayPal($request, $attempt, $config, $service),
            'webpay' => $this->returnWebpay($request, $attempt, $config, $service, $webpay),
            default => redirect()->route('planes.index')->withErrors(['plan' => 'Pasarela de pago no soportada.']),
        };
    }

    private function startMercadoPago(SubscriptionPaymentAttempt $attempt, PaymentConfig $config): Response
    {
        $response = Http::timeout(15)->connectTimeout(5)->withToken($config->mercadopago_access_token)
            ->post('https://api.mercadopago.com/checkout/preferences', [
                'items' => [[
                    'title' => $attempt->plan_snapshot['name'],
                    'quantity' => 1,
                    'unit_price' => (float) $attempt->amount,
                    'currency_id' => $attempt->currency,
                ]],
                'external_reference' => $attempt->reference,
                'back_urls' => [
                    'success' => route('planes.payment.return', $attempt->reference),
                    'pending' => route('planes.payment.return', $attempt->reference),
                    'failure' => route('planes.payment.cancel', $attempt->reference),
                ],
            ])->throw()->json();
        $url = $config->mercadopago_mode === 'sandbox' ? ($response['sandbox_init_point'] ?? null) : ($response['init_point'] ?? null);
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! is_string($host)
            || ! preg_match('/(^|\.)mercadopago\.(com|cl|com\.ar|com\.br|com\.mx)$/', $host) || empty($response['id'])) {
            throw new \RuntimeException('Respuesta incompleta del proveedor.');
        }
        $attempt->update(['provider_order_id' => (string) $response['id']]);

        return Inertia::location($url);
    }

    private function startPayPal(SubscriptionPaymentAttempt $attempt, PaymentConfig $config): Response
    {
        $baseUrl = $this->paypalBaseUrl($config);
        $token = $this->paypalAccessToken($config, $baseUrl);

        $paypalCurrency = $attempt->currency === 'CLP' ? 'USD' : $attempt->currency;
        $paypalAmount = $attempt->currency === 'CLP'
            ? round((float) $attempt->amount * (float) config('services.currency.clp_to_usd_rate', 0.0011), 2)
            : (float) $attempt->amount;

        if ($paypalAmount <= 0) {
            throw new \DomainException('El monto convertido a USD para PayPal debe ser mayor que cero.');
        }

        $formattedAmount = number_format($paypalAmount, 2, '.', '');
        $order = Http::timeout(15)->connectTimeout(5)->withToken($token)
            ->post("{$baseUrl}/v2/checkout/orders", [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $attempt->reference,
                    'custom_id' => $attempt->reference,
                    'description' => $attempt->plan_snapshot['name'],
                    'amount' => [
                        'currency_code' => $paypalCurrency,
                        'value' => $formattedAmount,
                    ],
                ]],
                'application_context' => [
                    'brand_name' => config('app.name', 'Plataforma'),
                    'return_url' => route('planes.payment.return', $attempt->reference),
                    'cancel_url' => route('planes.payment.cancel', $attempt->reference),
                    'user_action' => 'PAY_NOW',
                ],
            ])->throw()->json();

        $approveUrl = $this->paypalApprovalUrl($order);
        if (empty($order['id'])) {
            throw new \RuntimeException('Respuesta incompleta de PayPal.');
        }

        $attempt->update([
            'provider_order_id' => (string) $order['id'],
            'plan_snapshot' => [
                ...$attempt->plan_snapshot,
                'paypal_currency' => $paypalCurrency,
                'paypal_amount' => $formattedAmount,
            ],
        ]);

        return Inertia::location($approveUrl);
    }

    private function resumePayPal(SubscriptionPaymentAttempt $attempt, PaymentConfig $config, SubscriptionPaymentService $service): Response
    {
        $baseUrl = $this->paypalBaseUrl($config);
        $orderId = rawurlencode($attempt->provider_order_id);
        $response = Http::timeout(15)->connectTimeout(5)->withToken($this->paypalAccessToken($config, $baseUrl))
            ->get("{$baseUrl}/v2/checkout/orders/{$orderId}");

        if ($response->notFound() || $response->json('status') === 'VOIDED') {
            SubscriptionPaymentAttempt::whereKey($attempt->id)->where('status', 'pending')->update(['status' => 'failed']);

            throw new \DomainException('La orden de PayPal ya no está disponible. Puedes volver a pagar.');
        }

        $order = $response->throw()->json();
        if (($order['status'] ?? null) === 'COMPLETED') {
            $this->completePayPal($attempt, $order, $service);

            return redirect()->route('planes.index')->with('success', 'Pago confirmado y plan activado.');
        }
        if (($order['status'] ?? null) === 'APPROVED') {
            return Inertia::location(route('planes.payment.return', $attempt->reference));
        }

        return Inertia::location($this->paypalApprovalUrl($order));
    }

    /** @param array<string, mixed> $order */
    private function paypalApprovalUrl(array $order): string
    {
        $url = collect($order['links'] ?? [])->first(fn (array $link): bool => in_array($link['rel'] ?? null, ['approve', 'payer-action'], true))['href'] ?? null;
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! is_string($host) || ! preg_match('/(^|\.)paypal\.com$/', $host)) {
            throw new \RuntimeException('Respuesta incompleta de PayPal.');
        }

        return $url;
    }

    private function startWebpay(Request $request, SubscriptionPaymentAttempt $attempt, PaymentConfig $config, WebpayService $webpay): Response
    {
        if ($attempt->currency !== 'CLP') {
            throw new \DomainException('Webpay solo soporta pagos en Pesos Chilenos (CLP).');
        }

        $buyOrder = 'SUB-'.$attempt->id.'-'.substr(str_replace('-', '', $attempt->reference), 0, 12);
        $response = $webpay->createTransactionForConfig(
            $config,
            $buyOrder,
            $attempt->reference,
            (float) $attempt->amount,
            route('planes.payment.return', $attempt->reference),
        );

        $token = $response->getToken();
        $url = $response->getUrl();
        if (! is_string($token) || $token === '' || ! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new \RuntimeException('Respuesta incompleta de Webpay.');
        }

        $attempt->update([
            'provider_order_id' => $token,
            'plan_snapshot' => [
                ...$attempt->plan_snapshot,
                'webpay_buy_order' => $buyOrder,
            ],
        ]);
        $request->session()->put("webpay_redirect_{$attempt->reference}", $url);

        return Inertia::location(route('planes.payment.webpay', $attempt->reference));
    }

    private function returnMercadoPago(Request $request, SubscriptionPaymentAttempt $attempt, PaymentConfig $config, SubscriptionPaymentService $service): RedirectResponse
    {
        $paymentId = $request->query('payment_id');
        if (! $paymentId && $attempt->provider_order_id) {
            try {
                $results = Http::timeout(15)->connectTimeout(5)->withToken($config->mercadopago_access_token)
                    ->get('https://api.mercadopago.com/v1/payments/search', ['external_reference' => $attempt->reference, 'status' => 'approved'])
                    ->throw()->json('results', []);
                if (count($results) === 1 && isset($results[0]['id'])) {
                    $paymentId = (string) $results[0]['id'];
                }
            } catch (\Throwable $exception) {
                Log::warning('No se pudo consultar el pago de plan', ['attempt' => $attempt->reference, 'error' => $exception->getMessage()]);
            }
        }
        if (! is_string($paymentId) || ! preg_match('/^[0-9]+$/', $paymentId) || ! $attempt->provider_order_id) {
            return redirect()->route('planes.index')->withErrors(['plan' => 'El pago sigue pendiente de verificación.']);
        }
        try {
            $payment = Http::timeout(15)->connectTimeout(5)->withToken($config->mercadopago_access_token)
                ->get("https://api.mercadopago.com/v1/payments/{$paymentId}")->throw()->json();
            if ((string) ($payment['id'] ?? '') !== $paymentId || ($payment['status'] ?? null) !== 'approved'
                || ($payment['external_reference'] ?? null) !== $attempt->reference
                || ! is_numeric($payment['transaction_amount'] ?? null) || ! is_string($payment['currency_id'] ?? null)) {
                throw new \DomainException('Pago no aprobado o referencia incorrecta.');
            }
            $service->completeVerifiedPayment($attempt, $attempt->provider_order_id, $paymentId, (string) $payment['transaction_amount'], $payment['currency_id']);

            return redirect()->route('planes.index')->with('success', 'Pago confirmado y plan activado.');
        } catch (\Throwable $exception) {
            Log::warning('Pago de plan pendiente de verificación', ['attempt' => $attempt->reference, 'error' => $exception->getMessage()]);

            return redirect()->route('planes.index')->withErrors(['plan' => 'No se pudo confirmar el pago.']);
        }
    }

    private function returnPayPal(Request $request, SubscriptionPaymentAttempt $attempt, PaymentConfig $config, SubscriptionPaymentService $service): RedirectResponse
    {
        $orderId = $request->query('token') ?? $attempt->provider_order_id;
        if (! is_string($orderId) || $orderId === '' || $orderId !== $attempt->provider_order_id) {
            return redirect()->route('planes.index')->withErrors(['plan' => 'Orden de PayPal inválida o no encontrada.']);
        }

        try {
            $baseUrl = $this->paypalBaseUrl($config);
            $token = $this->paypalAccessToken($config, $baseUrl);
            $capture = Http::timeout(30)->connectTimeout(5)->withToken($token)
                ->withBody('{}', 'application/json')
                ->post("{$baseUrl}/v2/checkout/orders/{$orderId}/capture")
                ->throw()->json();

            $this->completePayPal($attempt, $capture, $service);

            return redirect()->route('planes.index')->with('success', 'Pago confirmado y plan activado.');
        } catch (\Throwable $exception) {
            Log::warning('No se pudo confirmar el pago de PayPal', ['attempt' => $attempt->reference, 'error' => $exception->getMessage()]);

            return redirect()->route('planes.index')->withErrors(['plan' => 'No se pudo confirmar el pago con PayPal.']);
        }
    }

    /** @param array<string, mixed> $order */
    private function completePayPal(SubscriptionPaymentAttempt $attempt, array $order, SubscriptionPaymentService $service): void
    {
        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;
        $captureId = (string) ($capture['id'] ?? '');
        $amount = number_format((float) ($capture['amount']['value'] ?? 0), 2, '.', '');
        $currency = $capture['amount']['currency_code'] ?? null;
        $expectedAmount = (string) ($attempt->plan_snapshot['paypal_amount'] ?? $attempt->amount);
        $expectedCurrency = $attempt->plan_snapshot['paypal_currency'] ?? $attempt->currency;

        if (($order['status'] ?? null) !== 'COMPLETED' || ($capture['status'] ?? null) !== 'COMPLETED'
            || $captureId === '' || $amount !== $expectedAmount || $currency !== $expectedCurrency) {
            throw new \DomainException('Captura de PayPal incompleta o monto incorrecto.');
        }

        $service->completeVerifiedPayment($attempt, $attempt->provider_order_id, $captureId, $attempt->amount, $attempt->currency);
    }

    private function returnWebpay(Request $request, SubscriptionPaymentAttempt $attempt, PaymentConfig $config, SubscriptionPaymentService $service, WebpayService $webpay): RedirectResponse
    {
        $tokenWs = $request->input('token_ws');
        $tbkToken = $request->input('TBK_TOKEN');

        if (! $tokenWs && $tbkToken) {
            if ($attempt->status === 'pending') {
                $attempt->update(['status' => 'cancelled']);
            }

            return redirect()->route('planes.index')->withErrors(['plan' => 'El pago en Webpay fue cancelado.']);
        }

        if (! is_string($tokenWs) || $tokenWs === '' || $tokenWs !== $attempt->provider_order_id) {
            return redirect()->route('planes.index')->withErrors(['plan' => 'Token de Webpay inválido o no coincide con el intento.']);
        }

        try {
            $result = $webpay->confirmTransactionForConfig($config, $tokenWs);
            $expectedBuyOrder = $attempt->plan_snapshot['webpay_buy_order'] ?? null;

            if ($result->getResponseCode() !== 0 || $result->getStatus() !== 'AUTHORIZED'
                || ($expectedBuyOrder !== null && $result->getBuyOrder() !== $expectedBuyOrder)) {
                throw new \DomainException('Transacción de Webpay no autorizada.');
            }

            $paymentId = (string) ($result->getAuthorizationCode() ?: $tokenWs);
            $amount = number_format((float) $result->getAmount(), 2, '.', '');
            $service->completeVerifiedPayment($attempt, $attempt->provider_order_id, $paymentId, $amount, 'CLP');

            return redirect()->route('planes.index')->with('success', 'Pago confirmado y plan activado.');
        } catch (\Throwable $exception) {
            Log::warning('No se pudo confirmar el pago de Webpay', ['attempt' => $attempt->reference, 'error' => $exception->getMessage()]);

            return redirect()->route('planes.index')->withErrors(['plan' => 'No se pudo confirmar el pago con Webpay.']);
        }
    }

    private function paypalBaseUrl(PaymentConfig $config): string
    {
        return $config->paypal_mode === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    private function paypalAccessToken(PaymentConfig $config, string $baseUrl): string
    {
        $response = Http::timeout(15)->connectTimeout(5)->asForm()
            ->withBasicAuth((string) $config->paypal_client_id, (string) $config->paypal_client_secret)
            ->post("{$baseUrl}/v1/oauth2/token", ['grant_type' => 'client_credentials'])
            ->throw()->json();

        $token = $response['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new \RuntimeException('No se pudo obtener el token de acceso de PayPal.');
        }

        return $token;
    }
}
