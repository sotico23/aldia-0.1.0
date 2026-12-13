<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\DriverPayout;
use App\Services\DriverPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DriverPayoutController extends Controller
{
    public function __construct(private readonly DriverPayoutService $payouts) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $this->payouts->visibleTo($user)->latest('id')->paginate(15);
        $items = DB::table('driver_payout_items')->whereIn('driver_payout_id', $page->getCollection()->modelKeys())
            ->orderBy('id')->get()->groupBy('driver_payout_id');

        return response()->json([
            'payouts' => $page->through(fn (DriverPayout $payout): array => [
                ...$payout->only([
                    'id', 'owner_id', 'driver_name', 'freelancer', 'amount',
                    'status', 'method', 'note', 'created_at', 'resolved_at',
                ]),
                'items' => $items->get($payout->id, collect()),
            ]),
            'can_resolve' => $user->hasRole('Master') || $user->can('flota.entregas.edit'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $payout): JsonResponse
    {
        abort_unless($request->user()->hasRole('Master') || $request->user()->can('flota.entregas.edit'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in([DriverPayout::Paid, DriverPayout::Rejected])],
            'note' => ['required', 'string', 'max:300'],
        ]);

        $this->payouts->resolve($request->user(), $payout, $data['status'], $data['note']);

        return response()->json(['success' => true]);
    }
}
