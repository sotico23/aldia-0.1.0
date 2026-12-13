<?php

namespace App\Support;

use App\Enums\PaymentStatus;
use App\Models\Pedido;
use App\Scopes\OwnerScope;

class MarketplaceCart
{
    public static function key(int|string $storeId): string
    {
        return 'carrito_tienda_'.$storeId;
    }

    public static function rememberPayment(Pedido $pedido, array $items): void
    {
        session()->put(self::paymentKey($pedido->public_profile_id), [
            'order_id' => $pedido->id,
            'items' => $items,
        ]);
    }

    public static function reconcilePayment(int $storeId): void
    {
        $key = self::paymentKey($storeId);
        $pending = session()->get($key);
        if ($pending === null || ! auth()->check()) {
            return;
        }

        $pedido = Pedido::withoutGlobalScope(OwnerScope::class)
            ->where('public_profile_id', $storeId)
            ->where('cliente_id', auth()->id())
            ->find($pending['order_id']);

        if ($pedido?->payment_status === PaymentStatus::Completed) {
            self::removePurchased($storeId, $pending['items']);
        }

        if (! $pedido || $pedido->payment_status?->isTerminal()) {
            session()->forget($key);
        }
    }

    public static function removePurchased(int $storeId, array $items): void
    {
        $key = self::key($storeId);
        $cart = session()->get($key, []);

        foreach ($items as $item) {
            $id = $item['producto_id'];
            $remaining = round(($cart[$id] ?? 0) - $item['cantidad'], 3);
            if ($remaining > 0) {
                $cart[$id] = $remaining;
            } else {
                unset($cart[$id]);
            }
        }

        if ($cart === []) {
            session()->forget($key);
        } else {
            session()->put($key, $cart);
        }
    }

    private static function paymentKey(int $storeId): string
    {
        return 'carrito_pago_pendiente_'.$storeId;
    }
}
