<?php

use App\Models\PublicProfile;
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

    $this->actingAs($owner)
        ->get(route('marketplace.advertise'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('marketplace/AdvertiseStore')
            ->where('store.id', $store->id)
            ->where('canRequest', true));

    $this->actingAs($owner)
        ->post(route('marketplace.advertise.store'), [
            'days' => 3,
            'note' => 'Promoción de fin de semana',
        ])
        ->assertRedirect(route('marketplace.advertise'));

    $adRequest = StoreAdRequest::query()->firstOrFail();
    expect($adRequest->public_profile_id)->toBe($store->id)
        ->and($adRequest->requested_days)->toBe(3)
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
    $this->actingAs($owner)
        ->post(route('marketplace.advertise.store'), ['days' => 2])
        ->assertSessionHasErrors('days');

    StoreAdRequest::query()->create([
        'public_profile_id' => $store->id,
        'user_id' => $owner->id,
        'requested_days' => 5,
        'status' => StoreAdRequest::STATUS_PENDING,
    ]);
    $this->post(route('marketplace.advertise.store'), ['days' => 7])
        ->assertSessionHasErrors('days');
});
