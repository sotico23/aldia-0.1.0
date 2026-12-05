<?php

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCoupon;
use App\Models\User;
use App\Scopes\BusinessScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'admin.web-settings.viewAny', 'guard_name' => 'web']);

    $this->master = User::factory()->create();
    $this->master->assignRole(Role::findOrCreate('Master', 'web'));
    $this->master->givePermissionTo('admin.web-settings.viewAny');
});

test('master can create a subscription coupon', function () {
    $this->actingAs($this->master)
        ->post(route('configuracion-web.subscription-coupons.store'), [
            'code' => '  promo-10  ',
            'days' => 10,
            'active' => true,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('subscription_coupons', [
        'code' => 'PROMO-10',
        'days' => 10,
        'active' => true,
    ]);
});

test('non master users cannot manage subscription coupons', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('admin.web-settings.viewAny');

    $this->actingAs($user)
        ->post(route('configuracion-web.subscription-coupons.store'), [
            'code' => 'PROMO-10',
            'days' => 10,
            'active' => true,
        ])
        ->assertForbidden();
});

test('coupon validation rejects invalid values and duplicate codes', function () {
    SubscriptionCoupon::factory()->create(['code' => 'EXISTING']);

    $this->actingAs($this->master)
        ->post(route('configuracion-web.subscription-coupons.store'), [
            'code' => 'bad code',
            'days' => 0,
            'active' => true,
        ])
        ->assertSessionHasErrors(['code', 'days']);

    $this->actingAs($this->master)
        ->post(route('configuracion-web.subscription-coupons.store'), [
            'code' => 'existing',
            'days' => 30,
            'active' => true,
        ])
        ->assertSessionHasErrors('code');
});

test('master can update a subscription coupon', function () {
    $coupon = SubscriptionCoupon::factory()->create([
        'code' => 'PROMO-10',
        'days' => 10,
        'active' => true,
    ]);

    $this->actingAs($this->master)
        ->put(route('configuracion-web.subscription-coupons.update', $coupon), [
            'code' => 'promo-365',
            'days' => 365,
            'active' => false,
        ])
        ->assertRedirect();

    $coupon->refresh();

    expect($coupon->code)->toBe('PROMO-365')
        ->and($coupon->days)->toBe(365)
        ->and($coupon->active)->toBeFalse();
});

test('master can delete a subscription coupon', function () {
    $coupon = SubscriptionCoupon::factory()->create();

    $this->actingAs($this->master)
        ->delete(route('configuracion-web.subscription-coupons.destroy', $coupon))
        ->assertRedirect();

    $this->assertSoftDeleted($coupon);
});

test('master can list coupon redemptions with user and subscription data', function () {
    $owner = User::factory()->create([
        'name' => 'Cliente Uno',
        'email' => 'cliente1@example.com',
        'trial_ends_at' => now()->subDay(),
    ]);
    $other = User::factory()->create([
        'name' => 'Cliente Dos',
        'email' => 'cliente2@example.com',
        'trial_ends_at' => now()->subDay(),
    ]);

    $coupon = SubscriptionCoupon::factory()->create([
        'code' => 'PROMO-30',
        'days' => 30,
    ]);
    $otherCoupon = SubscriptionCoupon::factory()->create([
        'code' => 'PROMO-7',
        'days' => 7,
    ]);

    DB::table('subscription_coupon_redemptions')->insert([
        [
            'subscription_coupon_id' => $otherCoupon->id,
            'business_id' => $other->id,
            'days' => 7,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ],
        [
            'subscription_coupon_id' => $coupon->id,
            'business_id' => $owner->id,
            'days' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $plan = Plan::create([
        'name' => 'Plan de prueba',
        'slug' => 'plan-redenciones',
        'price' => 0,
        'billing_cycle' => 'monthly',
        'active' => true,
    ]);

    Subscription::create([
        'business_id' => $owner->id,
        'plan_id' => $plan->id,
        'gateway' => 'manual',
        'status' => 'active',
        'price' => 0,
        'starts_at' => now(),
        'expires_at' => now()->addDays(20),
    ]);

    $response = $this->actingAs($this->master)
        ->getJson(route('configuracion-web.subscription-coupons.redemptions'))
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.coupon_code', 'PROMO-30')
        ->assertJsonPath('data.0.user_name', 'Cliente Uno')
        ->assertJsonPath('data.0.user_email', 'cliente1@example.com')
        ->assertJsonPath('data.0.days', 30)
        ->assertJsonPath('data.1.coupon_code', 'PROMO-7');

    expect($response->json('data.0.subscription_expires_at'))->not->toBeNull()
        ->and($response->json('data.1.subscription_expires_at'))->toBeNull();
});

test('coupon redemptions can be searched and are restricted to masters', function () {
    $owner = User::factory()->create([
        'name' => 'Ana',
        'email' => 'ana@example.com',
    ]);
    $coupon = SubscriptionCoupon::factory()->create(['code' => 'PROMO-ANA']);
    $coupon->businesses()->attach($owner->id, ['days' => 10]);

    $this->actingAs($this->master)
        ->getJson(route('configuracion-web.subscription-coupons.redemptions', [
            'search' => 'ANA',
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.coupon_code', 'PROMO-ANA');

    $user = User::factory()->create();
    $user->givePermissionTo('admin.web-settings.viewAny');

    $this->actingAs($user)
        ->getJson(route('configuracion-web.subscription-coupons.redemptions'))
        ->assertForbidden();
});

test('master sees subscription coupons in the deferred configuration prop', function () {
    SubscriptionCoupon::factory()->create(['code' => 'PROMO-30']);
    SubscriptionCoupon::factory()->create(['code' => 'PROMO-365']);

    $this->actingAs($this->master)
        ->get(route('configuracion-web.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/ConfiguracionWeb/Index')
            ->missing('subscriptionCoupons')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('subscriptionCoupons', 2)
                ->where('subscriptionCoupons.0.code', 'PROMO-365')
                ->where('subscriptionCoupons.1.code', 'PROMO-30')
            )
        );
});

test('planes page only exposes coupon redemption to the tenant owner', function () {
    $owner = User::factory()->create(['trial_ends_at' => now()->addDay()]);

    $this->actingAs($owner)
        ->get(route('planes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/Planes/Index')
            ->where('can_redeem_coupon', true)
        );

    $this->actingAs($owner);
    $child = User::factory()->create(['creator_id' => $owner->id]);

    $this->actingAs($child)
        ->get(route('planes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Backend/Planes/Index')
            ->where('can_redeem_coupon', false)
        );
});

test('owner can redeem a coupon to extend an active subscription', function () {
    $owner = User::factory()->create(['trial_ends_at' => now()->subDay()]);
    $plan = Plan::create([
        'name' => 'Plan mensual',
        'slug' => 'plan-mensual',
        'price' => 10000,
        'billing_cycle' => 'monthly',
        'active' => true,
    ]);
    $currentExpiry = now()->addDays(10);

    $subscription = Subscription::create([
        'business_id' => $owner->id,
        'plan_id' => $plan->id,
        'gateway' => 'manual',
        'status' => 'active',
        'price' => 10000,
        'starts_at' => now(),
        'expires_at' => $currentExpiry,
    ]);

    $coupon = SubscriptionCoupon::factory()->create(['days' => 15]);

    $this->actingAs($owner)
        ->post(route('planes.coupons.redeem'), [
            'code' => ' '.strtolower($coupon->code).' ',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $subscription->refresh();

    expect($subscription->status)->toBe('active')
        ->and($subscription->expires_at->toDateString())
        ->toBe($currentExpiry->copy()->addDays(15)->toDateString());

    $this->assertDatabaseHas('subscription_coupon_redemptions', [
        'subscription_coupon_id' => $coupon->id,
        'business_id' => $owner->id,
        'days' => 15,
    ]);

    $this->assertDatabaseHas('subscription_history', [
        'subscription_id' => $subscription->id,
        'action' => 'coupon_redeemed',
    ]);
});

test('redeeming a coupon creates a subscription when the owner has none', function () {
    $owner = User::factory()->create(['trial_ends_at' => now()->subDay()]);
    $coupon = SubscriptionCoupon::factory()->create(['days' => 30]);

    $this->actingAs($owner)
        ->post(route('planes.coupons.redeem'), ['code' => $coupon->code])
        ->assertRedirect();

    $subscription = Subscription::withoutGlobalScope(BusinessScope::class)
        ->where('business_id', $owner->id)
        ->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->plan->slug)->toBe('subscription-coupon')
        ->and($subscription->status)->toBe('active')
        ->and($subscription->expires_at->toDateString())
        ->toBe(now()->addDays(30)->toDateString());
});

test('inactive coupons cannot be redeemed', function () {
    $owner = User::factory()->create();
    $coupon = SubscriptionCoupon::factory()->create(['active' => false]);

    $this->actingAs($owner)
        ->post(route('planes.coupons.redeem'), ['code' => $coupon->code])
        ->assertSessionHasErrors('code');

    $this->assertDatabaseMissing('subscription_coupon_redemptions', [
        'subscription_coupon_id' => $coupon->id,
        'business_id' => $owner->id,
    ]);
});

test('a coupon can only be redeemed once per business', function () {
    $owner = User::factory()->create();
    $coupon = SubscriptionCoupon::factory()->create(['days' => 5]);

    $this->actingAs($owner)
        ->post(route('planes.coupons.redeem'), ['code' => $coupon->code])
        ->assertRedirect();

    $this->actingAs($owner)
        ->post(route('planes.coupons.redeem'), ['code' => $coupon->code])
        ->assertSessionHasErrors('code');

    expect(DB::table('subscription_coupon_redemptions')
        ->where('subscription_coupon_id', $coupon->id)
        ->where('business_id', $owner->id)
        ->count())->toBe(1);
});

test('only the tenant owner can redeem coupons', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner);
    $child = User::factory()->create(['creator_id' => $owner->id]);

    $coupon = SubscriptionCoupon::factory()->create();

    $this->actingAs($child)
        ->post(route('planes.coupons.redeem'), ['code' => $coupon->code])
        ->assertForbidden();

    $this->assertDatabaseMissing('subscription_coupon_redemptions', [
        'subscription_coupon_id' => $coupon->id,
        'business_id' => $owner->id,
    ]);
});
