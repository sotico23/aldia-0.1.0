<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PublicProfile;
use App\Scopes\OwnerScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreAdController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->string('search')->trim()->substr(0, 100)->toString();
        $slots = DB::table('store_ad_slots')->where('expires_at', '>', now())->pluck('expires_at', 'public_profile_id');
        $stores = PublicProfile::withoutGlobalScope(OwnerScope::class)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")))
            ->leftJoin('store_ad_slots as ads', fn ($join) => $join->on('ads.public_profile_id', '=', 'public_profiles.id')->where('ads.expires_at', '>', now()))
            ->orderByDesc('ads.expires_at')->orderBy('title')->orderBy('public_profiles.id')
            ->paginate(16, ['public_profiles.id', 'title', 'slug', 'is_active', 'ads.expires_at'])
            ->through(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'active' => (bool) $p->is_active, 'expires' => $p->expires_at ? Carbon::parse($p->expires_at)->toIso8601String() : null]);

        return response()->json(['stores' => $stores, 'occupied' => $slots->count()]);
    }

    public function update(Request $request, int $store): JsonResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'in:0,1,3,5,7']])['days'];
        DB::transaction(function () use ($store, $days): void {
            $slots = DB::table('store_ad_slots')->orderBy('id')->lockForUpdate()->get();
            $profile = PublicProfile::withoutGlobalScope(OwnerScope::class)->lockForUpdate()->findOrFail($store);
            $slot = $slots->firstWhere('public_profile_id', $store);
            if ($days === 0) {
                DB::table('store_ad_slots')->where('public_profile_id', $store)->update(['public_profile_id' => null, 'expires_at' => null]);

                return;
            }
            if (! $profile->is_active) {
                throw ValidationException::withMessages(['days' => 'Activa la tienda antes de anunciarla.']);
            }
            $now = now();
            $slot ??= $slots->first(fn ($row) => ! $row->public_profile_id || $row->expires_at <= $now->toDateTimeString());
            if (! $slot) {
                throw ValidationException::withMessages(['days' => 'Los cuatro espacios están ocupados. Retira un anuncio o espera su vencimiento.']);
            }
            DB::table('store_ad_slots')->where('id', $slot->id)->update(['public_profile_id' => $store, 'expires_at' => $now->addDays($days)]);
        }, 3);

        return response()->json(['success' => true]);
    }
}
