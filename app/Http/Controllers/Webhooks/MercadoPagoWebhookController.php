<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\Currency;
use App\Events\PaymentSuccessful;
use App\Events\WebhookReceived;
use App\Http\Controllers\Controller;
use App\Models\PaymentConfig;
use App\Models\Pedido;
use App\Models\Transaction;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Traits\ErpSyncTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MercadoPagoWebhookController extends Controller
{
    use ErpSyncTrait;

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $type = $payload['type'] ?? $payload['action'] ?? 'unknown';

        Log::info('MercadoPago webhook received', [
            'type' => $type,
            'data_id' => $payload['data']['id'] ?? null,
        ]);

        // La firma se verifica ANTES de cualquier dedupe o evento: un request
        // no verificado nunca debe contaminar la caché ni disparar listeners.
        $verification = $this->verifyOrigin($request);
        if ($verification === null) {
            Log::warning('MercadoPago webhook: origin verification failed');

            return response()->json(['error' => 'Invalid origin'], 400);
        }

        $dataId = $verification['data_id'];
        $status = (string) ($verification['payment']['status'] ?? $type);
        $dedupeKey = $dataId.'_'.$status;

        if ($this->isDuplicate($dedupeKey)) {
            Log::info('MercadoPago webhook: duplicate ignored', [
                'key' => $dedupeKey,
            ]);

            return response()->json(['status' => 'duplicate_ignored']);
        }

        // Dispatch webhook received event for logging/auditing (after verification).
        event(new WebhookReceived('mercadopago', $type, $payload, $verification['owner_id']));

        $this->logPayload($payload);

        try {
            return match ($type) {
                'payment' => $this->handlePaymentUpdated($payload, $verification['payment']),
                'payment.created' => $this->handlePaymentCreated($payload),
                'payment.updated' => $this->handlePaymentUpdated($payload, $verification['payment']),
                'merchant_order' => $this->handleMerchantOrder($payload),
                default => $this->handleUnknownEvent($payload),
            };
        } catch (\Exception $e) {
            Log::error('MercadoPago webhook: error processing', [
                'type' => $type,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Internal error'], 500);
        }
    }

    /**
     * @return array{data_id: string, payment: array<string, mixed>, owner_id: ?int}|null
     */
    protected function verifyOrigin(Request $request): ?array
    {
        $dataId = $request->input('data.id');
        if (! $dataId) {
            Log::warning('MercadoPago webhook: missing data.id in payload');

            return null;
        }

        $dataId = (string) $dataId;

        // Fetch payment details to get external_reference (tenant identifier)
        // Use fallback config for initial fetch since we don't know the tenant yet
        $payment = $this->fetchPaymentDetails($dataId, null, true);
        if (! $payment) {
            Log::warning('MercadoPago webhook: could not fetch payment details for verification', [
                'data_id' => $dataId,
            ]);

            return null;
        }

        $externalRef = $payment['external_reference'] ?? null;
        if (! $externalRef) {
            Log::warning('MercadoPago webhook: missing external_reference in payment', [
                'data_id' => $dataId,
            ]);

            return null;
        }

        $pedido = $this->findPedidoByExternalReference((string) $externalRef);

        if (! $pedido) {
            Log::warning('MercadoPago webhook: pedido not found for external_reference', [
                'external_reference' => $externalRef,
            ]);

            return null;
        }

        $config = PaymentConfig::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $pedido->owner_id)
            ->whereNotNull('mercadopago_access_token')
            ->where('mercadopago_active', true)
            ->first();

        if (! $config) {
            Log::warning('MercadoPago webhook: no payment config found for tenant', [
                'owner_id' => $pedido->owner_id,
            ]);

            return null;
        }

        $webhookSecret = $config->mercadopago_webhook_secret;
        if (! $webhookSecret) {
            Log::warning('MercadoPago webhook: no webhook secret configured for tenant, rejecting', [
                'owner_id' => $pedido->owner_id,
            ]);

            return null;
        }

        $signature = $request->header('X-MercadoPago-Signature');
        if (! $signature) {
            Log::warning('MercadoPago webhook: missing X-MercadoPago-Signature header');

            return null;
        }

        $parts = [];
        parse_str(str_replace(',', '&', $signature), $parts);
        $ts = $parts['ts'] ?? null;
        $hash = $parts['v1'] ?? null;

        if (! is_string($ts) || ! is_string($hash) || $ts === '' || $hash === '') {
            Log::warning('MercadoPago webhook: invalid signature format');

            return null;
        }

        if (! $this->isFreshTimestamp($ts)) {
            Log::warning('MercadoPago webhook: stale or invalid timestamp', [
                'ts' => $ts,
            ]);

            return null;
        }

        $requestId = $request->header('x-request-id') ?? '';
        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$ts};";
        $expectedHash = hash_hmac('sha256', $manifest, $webhookSecret);

        if (! hash_equals($expectedHash, $hash)) {
            return null;
        }

        return [
            'data_id' => $dataId,
            'payment' => $payment,
            'owner_id' => $pedido->owner_id,
        ];
    }

    private function isFreshTimestamp(string $ts): bool
    {
        if (! ctype_digit($ts)) {
            return false;
        }

        $timestamp = (int) $ts;
        if ($timestamp > 1_000_000_000_000) {
            $timestamp = (int) floor($timestamp / 1000);
        }

        return abs(now()->getTimestamp() - $timestamp) <= 300;
    }

    protected function isDuplicate(?string $eventId): bool
    {
        if (! $eventId) {
            return false;
        }

        // Cache::add es atómico: solo el primer request gana la clave.
        return ! cache()->add('mercadopago_webhook_'.$eventId, true, now()->addHours(24));
    }

    /**
     * Busca un pedido por numero_pedido (preferido) y solo cae a id numérico
     * si no existe coincidencia exacta de número, evitando colisiones entre
     * tenants.
     */
    protected function findPedidoByExternalReference(string $externalRef): ?Pedido
    {
        $pedido = Pedido::withoutGlobalScope(OwnerScope::class)
            ->where('numero_pedido', $externalRef)
            ->first();

        if (! $pedido && ctype_digit($externalRef)) {
            $pedido = Pedido::withoutGlobalScope(OwnerScope::class)
                ->where('id', (int) $externalRef)
                ->first();
        }

        return $pedido;
    }

    protected function logPayload(array $payload): void
    {
        Log::info('MercadoPago webhook payload', [
            'id' => $payload['id'] ?? null,
            'type' => $payload['type'] ?? null,
            'action' => $payload['action'] ?? null,
            'data_id' => $payload['data']['id'] ?? null,
        ]);
    }

    protected function fetchPaymentDetails(string $paymentId, ?int $ownerId = null, bool $allowFallback = false): ?array
    {
        $config = null;

        if ($ownerId) {
            $config = PaymentConfig::resolveForOwner($ownerId);
        }

        // Allow fallback to first available config ONLY for initial fetch to get external_reference
        if (! $config && $allowFallback) {
            $config = PaymentConfig::withoutGlobalScope(OwnerScope::class)
                ->whereNotNull('mercadopago_access_token')
                ->where('mercadopago_active', true)
                ->first();
        }

        if (! $config || ! $config->mercadopago_access_token) {
            Log::warning('MercadoPago: no payment config found for owner', [
                'owner_id' => $ownerId,
                'allow_fallback' => $allowFallback,
            ]);

            return null;
        }

        $response = Http::withToken($config->mercadopago_access_token)
            ->get("https://api.mercadopago.com/v1/payments/{$paymentId}");

        if ($response->failed()) {
            Log::error('MercadoPago: failed to fetch payment details', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);

            return null;
        }

        return $response->json();
    }

    protected function handlePaymentCreated(array $payload): JsonResponse
    {
        $dataId = $payload['data']['id'] ?? null;
        if (! $dataId) {
            return response()->json(['error' => 'No data ID'], 400);
        }

        return response()->json(['status' => 'ok']);
    }

    protected function handlePaymentUpdated(array $payload, ?array $initialPayment = null): JsonResponse
    {
        $dataId = $payload['data']['id'] ?? null;
        if (! $dataId) {
            return response()->json(['error' => 'No data ID'], 400);
        }

        $payment = $initialPayment ?? $this->fetchPaymentDetails($dataId, null, true);
        if (! $payment) {
            return response()->json(['error' => 'Could not fetch payment'], 502);
        }

        $externalRef = $payment['external_reference'] ?? null;
        $ownerId = null;

        if ($externalRef) {
            $pedido = $this->findPedidoByExternalReference((string) $externalRef);
            if ($pedido) {
                $ownerId = $pedido->owner_id;
            }
        }

        // Re-fetch with tenant-specific config for accurate payment details
        $payment = $this->fetchPaymentDetails($dataId, $ownerId);
        if (! $payment) {
            return response()->json(['error' => 'Could not fetch payment with tenant config'], 502);
        }

        $status = $payment['status'] ?? 'unknown';
        $externalRef = $payment['external_reference'] ?? null;
        $amount = $payment['transaction_amount'] ?? 0;
        $currency = $payment['currency_id'] ?? 'CLP';
        $netAmount = $payment['transaction_details']['net_received_amount'] ?? $amount;

        $metadata = [
            'mercadopago_payment_id' => $dataId,
            'status_detail' => $payment['status_detail'] ?? null,
            'payment_method' => $payment['payment_method_id'] ?? null,
            'installments' => $payment['installments'] ?? null,
        ];

        if ($status === 'approved' && $externalRef) {
            $pedido = $this->findPedidoByExternalReference((string) $externalRef);

            if ($pedido) {
                $transactionResult = DB::transaction(function () use ($pedido, $dataId, $metadata, $amount, $netAmount, $currency) {
                    $lockedPedido = Pedido::withoutGlobalScope(OwnerScope::class)
                        ->where('id', $pedido->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedPedido->payment_status === 'completed') {
                        return null;
                    }

                    if ((float) $amount !== (float) $lockedPedido->total) {
                        Log::error('MercadoPago webhook: amount mismatch - rejecting payment', [
                            'pedido_id' => $lockedPedido->id,
                            'expected' => $lockedPedido->total,
                            'received' => $amount,
                        ]);

                        return response()->json(['error' => 'Amount mismatch'], 400);
                    }

                    $expectedCurrency = $lockedPedido->currency ?? Currency::default();
                    if ($currency !== $expectedCurrency) {
                        Log::error('MercadoPago webhook: currency mismatch spoofing attempt', [
                            'pedido_id' => $lockedPedido->id,
                            'expected' => $expectedCurrency,
                            'received' => $currency,
                        ]);

                        return response()->json(['error' => 'Currency mismatch'], 400);
                    }

                    $lockedPedido->update([
                        'payment_status' => 'completed',
                        'estado' => 'confirmado',
                        'payment_id' => $dataId,
                        'payment_data' => $metadata,
                        'fecha_confirmacion' => now(),
                    ]);

                    $this->syncPedidoToErp($lockedPedido);

                    $transaction = Transaction::firstOrCreate(
                        [
                            'gateway' => 'mercadopago',
                            'gateway_transaction_id' => $dataId,
                        ],
                        [
                            'business_id' => $lockedPedido->owner_id ?? $lockedPedido->business_id,
                            'pedido_id' => $lockedPedido->id,
                            'user_id' => $lockedPedido->cliente_id,
                            'type' => 'customer_payment',
                            'status' => 'approved',
                            'currency' => $lockedPedido->currency ?? $this->resolveCurrencyForPedido($lockedPedido),
                            'amount' => $amount,
                            'fee' => $amount - $netAmount,
                            'net_amount' => $netAmount,
                            'metadata' => $metadata,
                            'processed_at' => now(),
                        ]
                    );

                    event(new PaymentSuccessful($transaction));

                    return null;
                });

                if ($transactionResult instanceof JsonResponse) {
                    return $transactionResult;
                }
            }
        } elseif (in_array($status, ['cancelled', 'rejected', 'refunded', 'chargeback'])) {
            Transaction::firstOrCreate(
                [
                    'gateway' => 'mercadopago',
                    'gateway_transaction_id' => $dataId,
                ],
                [
                    'type' => $status === 'refunded' ? 'refund' : ($status === 'chargeback' ? 'chargeback' : 'customer_payment'),
                    'status' => $status === 'refunded' ? 'refunded' : ($status === 'chargeback' ? 'chargeback' : 'failed'),
                    'currency' => $currency,
                    'amount' => $amount,
                    'fee' => 0,
                    'net_amount' => 0,
                    'metadata' => $metadata,
                    'processed_at' => now(),
                ]
            );
        }

        return response()->json(['status' => 'ok']);
    }

    protected function handleMerchantOrder(array $payload): JsonResponse
    {
        Log::info('MercadoPago: merchant_order webhook received', [
            'data_id' => $payload['data']['id'] ?? null,
        ]);

        return response()->json(['status' => 'ok']);
    }

    protected function handleUnknownEvent(array $payload): JsonResponse
    {
        Log::info('MercadoPago webhook: unknown event type', [
            'type' => $payload['type'] ?? null,
            'action' => $payload['action'] ?? null,
        ]);

        return response()->json(['status' => 'ignored']);
    }

    private function resolveCurrencyForPedido(Pedido $pedido): string
    {
        $ownerId = $pedido->owner_id ?? $pedido->business_id;
        $user = User::find($ownerId);

        if ($user && $user->country) {
            return Currency::fromCountry($user->country)->value;
        }

        return Currency::default();
    }

    protected function extractBusinessIdFromPayload(array $payload): ?int
    {
        $dataId = $payload['data']['id'] ?? null;
        if (! $dataId) {
            return null;
        }

        $payment = $this->fetchPaymentDetails($dataId, null, true);
        if (! $payment) {
            return null;
        }

        $externalRef = $payment['external_reference'] ?? null;
        if (! $externalRef) {
            return null;
        }

        $pedido = $this->findPedidoByExternalReference((string) $externalRef);

        return $pedido?->owner_id;
    }
}
