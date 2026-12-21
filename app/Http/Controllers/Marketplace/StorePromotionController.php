<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\StoreAdPackage;
use App\Models\StoreAdRequest;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StorePromotionController extends Controller
{
    public function create(Request $request): Response
    {
        $profile = $request->user()->publicProfile;
        $latestRequest = $profile?->adRequests()->latest()->first();
        $activeAd = $profile
            ? DB::table('store_ad_slots')->where('public_profile_id', $profile->id)
                ->where('expires_at', '>', now())->value('expires_at')
            : null;

        return Inertia::render('marketplace/AdvertiseStore', [
            'store' => $profile ? [
                'id' => $profile->id,
                'title' => $profile->title,
                'slug' => $profile->slug,
                'is_active' => $profile->is_active,
            ] : null,
            'latestRequest' => $latestRequest ? [
                'id' => $latestRequest->id,
                'days' => $latestRequest->requested_days,
                'price' => $latestRequest->requested_price,
                'status' => $latestRequest->status,
                'note' => $latestRequest->note,
                'created_at' => $latestRequest->created_at?->toIso8601String(),
            ] : null,
            'activeAdExpiresAt' => $activeAd,
            'packages' => StoreAdPackage::query()
                ->where('is_active', true)
                ->orderBy('days')
                ->get(['id', 'days', 'price'])
                ->map(fn (StoreAdPackage $package): array => [
                    'id' => $package->id,
                    'days' => $package->days,
                    'price' => $package->price,
                ]),
            'canRequest' => $profile?->is_active && $latestRequest?->status !== StoreAdRequest::STATUS_PENDING,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'package_id' => ['required', 'integer', 'exists:store_ad_packages,id,is_active,1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $profile = $request->user()->publicProfile()->lockForUpdate()->first();
            if (! $profile || ! $profile->is_active) {
                throw ValidationException::withMessages([
                    'store' => 'Configura y activa tu tienda pública antes de solicitar un anuncio.',
                ]);
            }

            $hasPending = $profile->adRequests()
                ->where('status', StoreAdRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();
            if ($hasPending) {
                throw ValidationException::withMessages([
                    'days' => 'Ya tienes una solicitud de anuncio pendiente de revisión.',
                ]);
            }

            $package = StoreAdPackage::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($validated['package_id']);
            if (! $package) {
                throw ValidationException::withMessages([
                    'package_id' => 'Ese plazo de publicidad ya no está disponible.',
                ]);
            }

            $profile->adRequests()->create([
                'user_id' => $request->user()->id,
                'package_id' => $package->id,
                'requested_days' => $package->days,
                'requested_price' => $package->price,
                'note' => $validated['note'] ?? null,
            ]);
        }, 3);

        return to_route('marketplace.advertise')->with('success', 'Tu solicitud de anuncio fue enviada al Master para revisión.');
    }
}
