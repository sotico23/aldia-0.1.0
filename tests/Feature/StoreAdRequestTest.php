<?php

use App\Models\PublicProfile;
use App\Models\StoreAdPackage;
use App\Models\StoreAdRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('lets a store owner request an advertisement and lets Master approve it', function () {
    $owner = User::factory()->create();
    $store = PublicProfile::factory()->for($owner)->create([
        'owner_id' => $owner->getOwnerId(),
        'is_active' => true,
    ]);
    $package = StoreAdPackage::query()->create([
        'days' => 3,
        'price' => 12500,
        'is_active' => true,
    ]);

    $this->actingAs($owner)
        ->get(route('marketplace.advertise'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('marketplace/AdvertiseStore')
            ->where('store.id', $store->id)
            ->where('canRequest', true));

    $this->actingAs($owner)
        ->post(route('marketplace.advertise.store'), [
            'package_id' => $package->id,
            'note' => 'Promoción de fin de semana',
        ])
        ->assertRedirect(route('marketplace.advertise'));

    $adRequest = StoreAdRequest::query()->firstOrFail();
    expect($adRequest->public_profile_id)->toBe($store->id)
        ->and($adRequest->requested_days)->toBe(3)
        ->and($adRequest->requested_price)->toBe(12500)
        ->and($adRequest->status)->toBe(StoreAdRequest::STATUS_PENDING);

    $master = User::factory()->create();
    $master->givePermissionTo(Permission::findOrCreate('admin.web-settings.viewAny', 'web'));
    $master->assignRole(Role::findOrCreate('Master', 'web'));

    $this->actingAs($master)
        ->patchJson(route('configuracion-web.ads.requests.respond', $adRequest->id), [
            'status' => StoreAdRequest::STATUS_APPROVED,
        ])
        ->assertOk();

    expect($adRequest->fresh()->status)->toBe(StoreAdRequest::STATUS_APPROVED);
    expect(DB::table('store_ad_slots')->where('public_profile_id', $store->id)->value('expires_at'))
        ->not->toBeNull();
});

it('rejects unsupported ad durations and duplicate pending requests', function () {
    $owner = User::factory()->create();
    $store = PublicProfile::factory()->for($owner)->create([
        'owner_id' => $owner->getOwnerId(),
        'is_active' => true,
    ]);
    $inactivePackage = StoreAdPackage::query()->create([
        'days' => 2,
        'price' => 5000,
        'is_active' => false,
    ]);
    $activePackage = StoreAdPackage::query()->create([
        'days' => 7,
        'price' => 25000,
        'is_active' => true,
    ]);

    $this->actingAs($owner)
        ->get(route('marketplace.advertise'))
        ->assertInertia(fn ($page) => $page->where('packages', []));

    $this->post(route('marketplace.advertise.store'), ['package_id' => $inactivePackage->id])
        ->assertSessionHasErrors('package_id');

    StoreAdRequest::query()->create([
        'public_profile_id' => $store->id,
        'user_id' => $owner->id,
        'package_id' => $activePackage->id,
        'requested_days' => 7,
        'requested_price' => 25000,
        'status' => StoreAdRequest::STATUS_PENDING,
    ]);
    $this->post(route('marketplace.advertise.store'), ['package_id' => $activePackage->id])
        ->assertSessionHasErrors('package_id');
});
