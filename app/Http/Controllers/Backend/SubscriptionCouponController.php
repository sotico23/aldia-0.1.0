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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    public function redemptions(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $perPage = min(50, max(5, (int) $request->query('per_page', 15)));

        $redemptions = DB::table('subscription_coupon_redemptions as r')
            ->join('subscription_coupons as c', 'c.id', '=', 'r.subscription_coupon_id')
            ->join('users as u', 'u.id', '=', 'r.business_id')
            ->select([
                'r.subscription_coupon_id',
                'r.business_id',
                'r.days',
                'r.created_at',
                'c.code as coupon_code',
                'u.name as user_name',
                'u.email as user_email',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('c.code', 'like', "%{$search}%")
                        ->orWhere('u.name', 'like', "%{$search}%")
                        ->orWhere('u.email', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.subscription_coupon_id')
            ->orderByDesc('r.business_id')
            ->paginate($perPage);

        $businessIds = collect($redemptions->items())->pluck('business_id')->unique()->values();

        $subscriptionExpiries = Subscription::withoutGlobalScope(BusinessScope::class)
            ->whereIn('business_id', $businessIds)
            ->whereIn('status', ['active', 'trial'])
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->groupBy('business_id')
            ->selectRaw('business_id, MAX(expires_at) as expires_at')
            ->pluck('expires_at', 'business_id');

        return response()->json([
            'data' => collect($redemptions->items())->map(function ($redemption) use ($subscriptionExpiries) {
                $expiresAt = $subscriptionExpiries[$redemption->business_id] ?? null;

                return [
                    'id' => $redemption->subscription_coupon_id.'-'.$redemption->business_id,
                    'coupon_code' => $redemption->coupon_code,
                    'user_name' => $redemption->user_name,
                    'user_email' => $redemption->user_email,
                    'days' => (int) $redemption->days,
                    'redeemed_at' => Carbon::parse($redemption->created_at)->toIso8601String(),
                    'subscription_expires_at' => $expiresAt ? Carbon::parse($expiresAt)->toIso8601String() : null,
                ];
            })->values(),
            'meta' => [
                'current_page' => $redemptions->currentPage(),
                'last_page' => $redemptions->lastPage(),
                'per_page' => $redemptions->perPage(),
                'total' => $redemptions->total(),
            ],
        ]);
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
