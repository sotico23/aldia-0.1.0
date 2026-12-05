<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveSubscriptionCouponRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCoupon;
use App\Models\User;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionCouponController extends Controller
{
    public function store(SaveSubscriptionCouponRequest $request): RedirectResponse
    {
        SubscriptionCoupon::create($request->validated());

        return back()->with('success', 'Cupón de suscripción creado.');
    }

    public function update(SaveSubscriptionCouponRequest $request, SubscriptionCoupon $coupon): RedirectResponse
    {
        $coupon->update($request->validated());

        return back()->with('success', 'Cupón de suscripción actualizado.');
    }

    public function destroy(SubscriptionCoupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', 'Cupón de suscripción eliminado.');
    }

    public function redeem(Request $request): RedirectResponse
    {
        $ownerId = $request->user()->getOwnerId();
        abort_unless($request->user()->id === $ownerId, 403);

        $validated = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $code = Str::upper(trim($validated['code']));

        $days = DB::transaction(function () use ($ownerId, $code): int {
            $owner = User::withoutGlobalScope(OwnerScope::class)->lockForUpdate()->findOrFail($ownerId);
            $coupon = SubscriptionCoupon::where('code', $code)->where('active', true)->lockForUpdate()->first();

            if (! $coupon) {
                throw ValidationException::withMessages(['code' => 'El cupón no es válido o está desactivado.']);
            }

            if ($coupon->businesses()->newPivotQuery()->where('business_id', $ownerId)->exists()) {
                throw ValidationException::withMessages(['code' => 'Esta cuenta ya canjeó el cupón.']);
            }

            $this->extendSubscription($owner, $coupon);
            $coupon->businesses()->attach($ownerId, ['days' => $coupon->days]);

            return $coupon->days;
        }, 3);

        return back()->with('success', $days === 1
            ? 'Se agregó 1 día a tu suscripción.'
            : "Se agregaron {$days} días a tu suscripción.");
    }

    private function extendSubscription(User $owner, SubscriptionCoupon $coupon): void
    {
        $now = now();
        $subscription = Subscription::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $owner->id)
            ->active()
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('expires_at')
            ->lockForUpdate()
            ->first();

        if ($subscription && $subscription->expires_at === null) {
            throw ValidationException::withMessages(['code' => 'Tu suscripción actual no tiene vencimiento.']);
        }

        $expiresAt = max($now, $subscription?->expires_at ?? $now, $owner->trial_ends_at ?? $now)->copy()->addDays($coupon->days);

        if ($subscription) {
            $subscription->update(['status' => 'active', 'expires_at' => $expiresAt]);
        } else {
            $plan = Plan::firstOrCreate(['slug' => 'subscription-coupon'], ['name' => 'Suscripción por cupón']);
            $subscription = Subscription::create([
                'business_id' => $owner->id,
                'plan_id' => $plan->id,
                'gateway' => 'manual',
                'status' => 'active',
                'price' => 0,
                'starts_at' => $now,
                'expires_at' => $expiresAt,
                'metadata' => ['auto_renewal' => false],
            ]);
        }

        $subscription->recordHistory('coupon_redeemed', [
            'coupon_id' => $coupon->id,
            'days' => $coupon->days,
            'expires_at' => $expiresAt->toISOString(),
        ]);
    }
}
