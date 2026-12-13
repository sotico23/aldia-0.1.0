<?php

namespace App\Services;

use App\Models\DriverPaymentMethod;
use App\Models\DriverPayout;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\Setting;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DriverPayoutService
{
    public function driver(User $user): Repartidor
    {
        return Repartidor::withoutGlobalScope(OwnerScope::class)
            ->where('user_id', $user->id)->firstOrFail();
    }

    public function eligibleFrom(): ?string
    {
        return Setting::query()->where('key', 'driver_payout_eligible_from')->first()?->value ?: null;
    }

    /** @return Collection<int, Pedido> */
    private function availableOrders(int $userId, ?int $ownerId = null): Collection
    {
        $eligibleFrom = $this->eligibleFrom();
        if ($eligibleFrom === null) {
            return Pedido::query()->getModel()->newCollection();
        }

        $orders = Pedido::withoutGlobalScope(OwnerScope::class)
            ->with(['pickupStore:id,title,user_id', 'ownerStore:id,title,user_id'])
            ->where('repartidor_id', $userId)
            ->where('estado', 'entregado')
            ->where('hora_entregado', '>=', $eligibleFrom)
            ->where('ganancia_repartidor', '>=', 0.5)
            ->when($ownerId !== null, fn (Builder $query) => $query->where('owner_id', $ownerId))
            ->orderBy('id')
            ->get();

        $allocated = DB::table('driver_payout_items as item')
            ->join('driver_payouts as payout', 'payout.id', '=', 'item.driver_payout_id')
            ->where('payout.user_id', $userId)
            ->whereIn('payout.status', [DriverPayout::Pending, DriverPayout::Paid])
            ->selectRaw('item.pedido_id, SUM(item.amount) as allocated')
            ->groupBy('item.pedido_id')->pluck('allocated', 'item.pedido_id');

        foreach ($orders as $order) {
            $order->setAttribute('available_clp', max(0, (int) round((float) $order->ganancia_repartidor) - (int) ($allocated[$order->id] ?? 0)));
        }

        return $orders->filter(fn (Pedido $order) => $order->available_clp > 0);
    }

    private function storeName(Pedido $order): string
    {
        // A linked marketplace profile must belong to the order's merchant.
        $pickup = $order->pickupStore;

        return ($pickup && (int) $pickup->user_id === (int) $order->owner_id ? $pickup->title : null)
            ?: $order->ownerStore?->title
            ?: "Comercio #{$order->owner_id}";
    }

    public function balances(int $userId): array
    {
        return $this->availableOrders($userId)->groupBy('owner_id')
            ->map(fn (Collection $orders): array => [
                'owner_id' => (int) $orders->first()->owner_id,
                'store_name' => $this->storeName($orders->first()),
                'available' => (int) $orders->sum('available_clp'),
            ])->values()->all();
    }

    /** @param array{owner_id: int, method_id: int, amount?: int|null, request_key: string} $data */
    public function request(User $user, array $data): DriverPayout
    {
        return DB::transaction(function () use ($user, $data): DriverPayout {
            $driver = Repartidor::withoutGlobalScope(OwnerScope::class)
                ->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $existing = DriverPayout::query()->where('user_id', $user->id)
                ->where('request_key', $data['request_key'])->first();
            if ($existing) {
                return $existing;
            }

            $method = DriverPaymentMethod::query()->where('user_id', $user->id)
                ->lockForUpdate()->findOrFail($data['method_id']);
            $orders = $this->availableOrders($user->id, $data['owner_id']);
            $available = (int) $orders->sum('available_clp');
            $amount = $data['amount'] ?? $available;
            if ($amount < 1 || $amount > $available) {
                throw ValidationException::withMessages(['amount' => 'El monto supera el saldo disponible o no hay ganancias para retirar.']);
            }

            $payout = DriverPayout::create([
                'user_id' => $user->id,
                'owner_id' => $data['owner_id'],
                'driver_name' => $user->name,
                'freelancer' => $driver->isFreelancer(),
                'amount' => $amount,
                'method' => $method->only(['type', 'label', 'details']),
                'request_key' => $data['request_key'],
            ]);

            $origins = DB::table('delivery_asignaciones')->whereIn('pedido_id', $orders->modelKeys())
                ->where('repartidor_id', $user->id)->orderBy('id')->pluck('motivo', 'pedido_id');
            $items = [];
            $remaining = $amount;
            foreach ($orders as $order) {
                $allocated = min($remaining, (int) $order->available_clp);
                $items[] = [
                    'driver_payout_id' => $payout->id,
                    'pedido_id' => $order->id,
                    'order_number' => $order->numero_pedido,
                    'owner_id' => $order->owner_id,
                    'store_name' => $this->storeName($order),
                    'origin' => $origins[$order->id] ?? null,
                    'amount' => $allocated,
                ];
                $remaining -= $allocated;
                if ($remaining === 0) {
                    break;
                }
            }
            DB::table('driver_payout_items')->insert($items);

            return $payout;
        }, 3);
    }

    public function visibleTo(User $user): Builder
    {
        $ownerId = $user->getOwnerId();

        return DriverPayout::query()->where(function (Builder $query) use ($user, $ownerId): void {
            $query->where(fn (Builder $own) => $own->where('freelancer', false)
                ->where('owner_id', $ownerId)->where('owner_id', $user->id));
            if ($user->hasRole('Master')) {
                $query->orWhere('freelancer', true);
            }
        });
    }

    public function resolve(User $user, int $id, string $status, string $note): void
    {
        DB::transaction(function () use ($user, $id, $status, $note): void {
            $payout = $this->visibleTo($user)->lockForUpdate()->findOrFail($id);
            if ($payout->status === $status) {
                return;
            }
            if ($payout->status !== DriverPayout::Pending) {
                throw ValidationException::withMessages(['status' => 'La solicitud ya fue resuelta.']);
            }

            $payout->update([
                'status' => $status,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'note' => $note,
            ]);
        }, 3);
    }
}
