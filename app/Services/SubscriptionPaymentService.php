<?php

namespace App\Services;

use App\Models\PaymentConfig;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentAttempt;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WebSetting;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

class SubscriptionPaymentService
{
    public function __construct(private PaymentGatewayResolver $gateways) {}

    public function fingerprint(array $plan, string $currency): string
    {
        return hash('sha256', json_encode([$plan, $currency], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function createAttempt(User $user, int $planIndex, string $fingerprint, string $gateway): SubscriptionPaymentAttempt
    {
        $settings = WebSetting::getSettings();
        $plans = is_array($settings->planes) ? array_values($settings->planes) : [];
        $plan = $plans[$planIndex] ?? null;
        $currency = (string) ($settings->default_currency ?? 'CLP');
        if (! $settings->subscriptions_active || ! is_array($plan) || ! hash_equals($this->fingerprint($plan, $currency), $fingerprint)) {
            throw ValidationException::withMessages(['plan' => 'El plan cambió o ya no está disponible. Actualiza la página.']);
        }

        $name = trim((string) ($plan['nombre'] ?? ''));
        $period = Str::lower(trim((string) ($plan['periodo'] ?? '')));
        $cycles = ['/mes' => 'monthly', 'mes' => 'monthly', 'mensual' => 'monthly', '/año' => 'yearly', 'año' => 'yearly', 'anual' => 'yearly'];
        $hasExplicitDuration = isset($plan['duracion_valor'], $plan['duracion_unidad'])
            && (int) $plan['duracion_valor'] >= 1
            && in_array($plan['duracion_unidad'], ['days', 'months', 'years'], true);

        if ($name === '' || in_array(Str::lower($name), ['gratuito', 'corporativo'], true) || (! $hasExplicitDuration && ! isset($cycles[$period]))) {
            throw ValidationException::withMessages(['plan' => 'El plan no tiene un período o duración de cobro válido.']);
        }

        if ($hasExplicitDuration) {
            $durationValue = (int) $plan['duracion_valor'];
            $durationUnit = (string) $plan['duracion_unidad'];
            $billingCycle = $durationUnit === 'years' ? 'yearly' : 'monthly';
        } else {
            $billingCycle = $cycles[$period];
            $durationValue = 1;
            $durationUnit = $billingCycle === 'yearly' ? 'years' : 'months';
        }

        $permissions = array_values(array_unique(array_filter(
            is_array($plan['permisos'] ?? null) ? $plan['permisos'] : [],
            'is_string'
        )));

        $amount = $this->parseAmount((string) ($plan['precio'] ?? ''));
        $master = User::withoutGlobalScope(OwnerScope::class)->role('Master', 'web')->first();
        $config = $master ? PaymentConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $master->id)->first() : null;
        $states = $this->gateways->states($config);
        if (! isset($states[$gateway]) || ! $states[$gateway]['available'] || ($config->platform_gateways !== null && ! in_array($gateway, $config->platform_gateways, true))) {
            throw ValidationException::withMessages(['gateway' => 'La pasarela seleccionada no está disponible.']);
        }

        $ownerId = $user->getOwnerId();

        return DB::transaction(function () use ($ownerId, $config, $gateway, $amount, $currency, $name, $billingCycle, $durationValue, $durationUnit, $permissions, $plan): SubscriptionPaymentAttempt {
            User::withoutGlobalScope(OwnerScope::class)->whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $hasActiveTrial = Subscription::withoutGlobalScope(BusinessScope::class)
                ->where('business_id', $ownerId)
                ->where('status', 'trial')
                ->where('trial_ends_at', '>', now())
                ->exists();
            if ($hasActiveTrial) {
                throw ValidationException::withMessages(['plan' => 'La prueba gratuita sigue vigente; podrás pagar cuando finalice.']);
            }
            $snapshot = [
                'name' => $name,
                'billing_cycle' => $billingCycle,
                'duration_value' => $durationValue,
                'duration_unit' => $durationUnit,
                'permissions' => $permissions,
                'features' => array_values((array) ($plan['caracteristicas'] ?? [])),
            ];
            $pending = SubscriptionPaymentAttempt::where('business_id', $ownerId)->where('status', 'pending')->first();
            if ($pending) {
                if ($gateway === 'paypal' && $pending->gateway === $gateway && $pending->provider_order_id
                    && $pending->payment_config_id === $config->id && $pending->amount === $amount
                    && $pending->currency === $currency && array_intersect_key($pending->plan_snapshot, $snapshot) == $snapshot) {
                    return $pending;
                }

                throw ValidationException::withMessages(['plan' => 'Ya existe un intento de pago pendiente.']);
            }

            return SubscriptionPaymentAttempt::create([
                'reference' => (string) Str::uuid(),
                'business_id' => $ownerId,
                'payment_config_id' => $config->id,
                'gateway' => $gateway,
                'amount' => $amount,
                'currency' => $currency,
                'plan_snapshot' => $snapshot,
            ]);
        });
    }

    public function completeVerifiedPayment(SubscriptionPaymentAttempt $attempt, string $orderId, string $paymentId, string $amount, string $currency): Subscription
    {
        if ($orderId === '' || $paymentId === '' || ! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Datos de pago inválidos.');
        }

        return DB::transaction(function () use ($attempt, $orderId, $paymentId, $amount, $currency): Subscription {
            User::withoutGlobalScope(OwnerScope::class)->whereKey($attempt->business_id)->lockForUpdate()->firstOrFail();
            $locked = SubscriptionPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->provider_order_id !== $orderId || $locked->currency !== $currency
                || number_format((float) $amount, 2, '.', '') !== $locked->amount) {
                throw new \DomainException('El pago no coincide con el intento.');
            }
            if ($locked->status === 'completed') {
                if ($locked->provider_payment_id !== $paymentId || ! $locked->subscription_id) {
                    throw new \DomainException('El pago ya fue conciliado con otro identificador.');
                }

                return Subscription::withoutGlobalScope(BusinessScope::class)->findOrFail($locked->subscription_id);
            }
            if ($locked->status !== 'pending') {
                throw new \DomainException('El intento no está pendiente.');
            }

            $snapshot = $locked->plan_snapshot;
            $durationValue = max(1, (int) ($snapshot['duration_value'] ?? 1));
            $durationUnit = $snapshot['duration_unit'] ?? (($snapshot['billing_cycle'] ?? 'monthly') === 'yearly' ? 'years' : 'months');
            $expiresAt = match ($durationUnit) {
                'days' => now()->addDays($durationValue),
                'years' => now()->addYears($durationValue),
                default => now()->addMonths($durationValue),
            };
            $planPermissions = array_values(array_filter(
                is_array($snapshot['permissions'] ?? null) ? $snapshot['permissions'] : [],
                'is_string'
            ));

            $plan = Plan::firstOrCreate(
                ['slug' => 'pago-'.$locked->reference],
                ['name' => $snapshot['name'], 'price' => $locked->amount, 'billing_cycle' => $snapshot['billing_cycle'], 'features' => $snapshot['features'], 'active' => true],
            );
            Subscription::withoutGlobalScope(BusinessScope::class)->where('business_id', $locked->business_id)
                ->whereIn('status', ['trial', 'active'])->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $subscription = Subscription::create([
                'business_id' => $locked->business_id, 'plan_id' => $plan->id, 'gateway' => $locked->gateway,
                'status' => 'active', 'price' => $locked->amount, 'starts_at' => now(),
                'expires_at' => $expiresAt,
                'metadata' => [
                    'currency' => $locked->currency,
                    'plan_snapshot' => $snapshot,
                    'duration_value' => $durationValue,
                    'duration_unit' => $durationUnit,
                    'permissions' => $planPermissions,
                    'auto_renewal' => false,
                ],
            ]);
            if ($planPermissions !== []) {
                $owner = User::withoutGlobalScope(OwnerScope::class)->find($locked->business_id);
                if ($owner) {
                    $validPermissions = Permission::whereIn('name', $planPermissions)->pluck('name')->all();
                    $owner->syncPermissions($validPermissions);
                }
            }
            $subscription->recordHistory('activated', ['payment_attempt' => $locked->reference, 'gateway' => $locked->gateway]);
            Transaction::create([
                'business_id' => $locked->business_id, 'subscription_id' => $subscription->id,
                'gateway' => $locked->gateway, 'gateway_transaction_id' => $paymentId,
                'type' => 'subscription_payment', 'status' => 'approved', 'amount' => $locked->amount,
                'currency' => $locked->currency, 'fee' => 0, 'net_amount' => $locked->amount,
                'metadata' => ['payment_attempt' => $locked->reference, 'provider_order_id' => $orderId],
                'processed_at' => now(),
            ]);
            $locked->update(['status' => 'completed', 'provider_payment_id' => $paymentId, 'subscription_id' => $subscription->id]);

            return $subscription;
        });
    }

    private function parseAmount(string $price): string
    {
        $value = trim(str_replace(['$', ' '], '', $price));
        if (! preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)(?:,[0-9]{1,2})?$|^[0-9]+\.[0-9]{1,2}$/', $value)) {
            throw ValidationException::withMessages(['plan' => 'El precio del plan no tiene un formato válido.']);
        }
        if (str_contains($value, ',')) {
            $value = str_replace(',', '.', str_replace('.', '', $value));
        } elseif (preg_match('/\.[0-9]{3}$/', $value)) {
            $value = str_replace('.', '', $value);
        }
        if ((float) $value <= 0 || (float) $value > 9999999999.99) {
            throw ValidationException::withMessages(['plan' => 'El precio del plan debe ser mayor que cero.']);
        }

        return number_format((float) $value, 2, '.', '');
    }
}
