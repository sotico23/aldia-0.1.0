<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PublicProfile;
use App\Models\StoreAdRequest;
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

        $requests = StoreAdRequest::query()
            ->with([
                'store' => fn ($query) => $query->withoutGlobalScope(OwnerScope::class),
                'requester:id,name,email',
            ])
            ->where('status', StoreAdRequest::STATUS_PENDING)
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (StoreAdRequest $adRequest): array => [
                'id' => $adRequest->id,
                'days' => $adRequest->requested_days,
                'note' => $adRequest->note,
                'created_at' => $adRequest->created_at?->toIso8601String(),
                'store' => [
                    'id' => $adRequest->store?->id,
                    'title' => $adRequest->store?->title ?? 'Tienda eliminada',
                    'slug' => $adRequest->store?->slug,
                    'active' => (bool) $adRequest->store?->is_active,
                ],
                'requester' => [
                    'name' => $adRequest->requester?->name,
                    'email' => $adRequest->requester?->email,
                ],
            ]);

        return response()->json([
            'stores' => $stores,
            'occupied' => $slots->count(),
            'requests' => $requests,
        ]);
    }

    public function update(Request $request, int $store): JsonResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'in:0,1,3,5,7']])['days'];
        DB::transaction(fn () => $this->setAdDuration($store, $days), 3);

        return response()->json(['success' => true]);
    }

    public function respond(Request $request, int $adRequest): JsonResponse
    {
        $status = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ])['status'];

        DB::transaction(function () use ($request, $adRequest, $status): void {
            $promotionRequest = StoreAdRequest::query()->lockForUpdate()->findOrFail($adRequest);
            if ($promotionRequest->status !== StoreAdRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => 'Esta solicitud ya fue revisada.',
                ]);
            }
            if ($status === StoreAdRequest::STATUS_APPROVED) {
                $this->setAdDuration($promotionRequest->public_profile_id, $promotionRequest->requested_days);
            }
            $promotionRequest->update([
                'status' => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }, 3);

        return response()->json(['success' => true]);
    }

    private function setAdDuration(int $store, int $days): void
    {
        $slots = DB::table('store_ad_slots')->orderBy('id')->lockForUpdate()->get();
        $profile = PublicProfile::withoutGlobalScope(OwnerScope::class)
            ->lockForUpdate()
            ->findOrFail($store);
        $slot = $slots->firstWhere('public_profile_id', $store);
        if ($days === 0) {
            DB::table('store_ad_slots')
                ->where('public_profile_id', $store)
                ->update(['public_profile_id' => null, 'expires_at' => null]);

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
        DB::table('store_ad_slots')->where('id', $slot->id)->update([
            'public_profile_id' => $store,
            'expires_at' => $now->addDays($days),
        ]);
    }
}
