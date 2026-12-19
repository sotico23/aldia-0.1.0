<?php

namespace App\Services;

use App\Events\DeliveryOrderPoolUpdated;
use App\Models\DeliveryConfig;
use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Scopes\OwnerScope;
use Illuminate\Pagination\LengthAwarePaginator;

class PedidoPoolService
{
    public static function canManageOffer(Pedido $order): bool
    {
        return $order->pool_entrada_at !== null && in_array($order->estado, ['pendiente', 'preparando'], true)
            && $order->repartidor_id === null && $order->hora_aceptado === null
            && $order->hora_recogido === null && $order->hora_entregado === null;
    }

    public static function offerAmount(Pedido $order): int
    {
        return (int) round($order->ganancia_repartidor ?? $order->costoEnvioEfectivo());
    }

    public function offersForOwner(int $ownerId, string $search): LengthAwarePaginator
    {
        $term = '%'.$search.'%';

        return Pedido::query()->where('owner_id', $ownerId)
            ->where(fn ($q) => $q->whereNotNull('pool_entrada_at')
                ->orWhere(fn ($q) => $q->whereNotNull('repartidor_id')->whereHas('entrega', fn ($e) => $e->where('owner_id', $ownerId))))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('numero_pedido', 'like', $term)
                ->orWhere('nombre_cliente', 'like', $term)
                ->orWhereHas('entrega.venta', fn ($v) => $v->where('owner_id', $ownerId)->where('numero', 'like', $term))
                ->orWhereHas('repartidor', fn ($r) => $r->where('name', 'like', $term))))
            ->with(['entrega' => fn ($q) => $q->where('owner_id', $ownerId)->with('venta:id,numero'), 'repartidor:id,name', 'items:id,pedido_id,nombre_producto,cantidad'])
            ->orderByRaw('COALESCE(pool_entrada_at,hora_aceptado,created_at) DESC')->orderByDesc('id')
            ->paginate(15, ['*'], 'pool_page')->withQueryString()
            ->through(function (Pedido $order): array {
                $direct = $order->pool_entrada_at === null;
                $status = match (true) {
                    $order->estado === 'cancelado' => 'Cancelada',
                    $order->estado === 'entregado' || $order->hora_entregado !== null => 'Entregada',
                    $order->hora_recogido !== null => 'En ruta',
                    $order->repartidor_id !== null || $order->hora_aceptado !== null => $direct ? 'Asignada' : 'Aceptada',
                    $order->pool_bloqueado => 'Retirada',
                    $order->pool_visible_at?->isFuture() === true => 'En pausa',
                    self::canManageOffer($order) => 'En espera',
                    default => 'Cerrada',
                };

                return [
                    'id' => $order->id, 'numero' => $order->numero_pedido, 'venta' => $order->entrega?->venta?->numero,
                    'cliente' => $order->nombre_cliente, 'direccion' => $order->direccion_cliente, 'notas' => $order->notas,
                    'estado' => $status, 'directa' => $direct, 'editable' => self::canManageOffer($order),
                    'repartidor' => $order->repartidor?->name, 'pago' => self::offerAmount($order), 'variable' => $order->ganancia_repartidor === null,
                    'publicada' => $order->pool_entrada_at?->toISOString(), 'aceptada' => $order->hora_aceptado?->toISOString(),
                    'visible' => $order->pool_visible_at?->toISOString(), 'reenvios' => (int) $order->pool_reenvios,
                    'items' => $order->items->map(fn ($item): array => ['nombre' => $item->nombre_producto, 'cantidad' => (float) $item->cantidad]),
                ];
            });
    }

    /**
     * Pone un pedido en el pool cuando el vendedor lo pasa a preparando:
     * registra la entrada, resetea bloqueos del ciclo anterior y emite broadcast.
     */
    public function ingresarAlPool(Pedido $pedido): void
    {
        if ($pedido->estado !== 'preparando' || $pedido->repartidor_id !== null || $pedido->hora_aceptado !== null) {
            return;
        }

        $pedido->update([
            'pool_entrada_at' => $pedido->pool_entrada_at ?? now(),
            'pool_bloqueado' => false,
            // Un reemplazo manual debe estar visible de inmediato: sin limpiar
            // el cooldown de un rechazo anterior, el broadcast se emite pero
            // disponibleEnPool() sigue ocultando el pedido.
            'pool_visible_at' => null,
        ]);

        $pedido->refresh();
        broadcast(new DeliveryOrderPoolUpdated($pedido, 'nuevo'));
    }

    /**
     * Devuelve un pedido al pool tras un rechazo/timeout/liberacion. Respeta
     * el limite de reenvios (pool_reenvios_max) y el cooldown de reingreso
     * (pool_reenvio_min) configurados por tenant.
     *
     * @return string 'reenviado' | 'bloqueado'
     */
    public function devolverAlPool(
        Pedido $pedido,
        string $motivo,
        ?int $changedBy = null,
        bool $contarReenvio = true,
        ?string $motivoLog = null,
    ): string {
        if ($pedido->pool_bloqueado) {
            return 'bloqueado';
        }

        $config = DeliveryConfig::query()
            ->withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $pedido->owner_id)
            ->first();

        $reenvios = $pedido->pool_reenvios + ($contarReenvio ? 1 : 0);
        $maxReenvios = $config?->pool_reenvios_max;
        $bloqueado = $maxReenvios !== null && $contarReenvio && $reenvios >= $maxReenvios;
        $repartidorAnterior = $pedido->repartidor_id;
        $motivoLog = $motivoLog ?? $motivo;

        $pedido->update([
            'repartidor_id' => null,
            'hora_aceptado' => null,
            'pool_reenvios' => $reenvios,
            'pool_entrada_at' => now(),
            'pool_bloqueado' => $bloqueado,
            'pool_visible_at' => $bloqueado ? null : now()->addMinutes($config?->pool_reenvio_min ?? 30),
        ]);

        PedidoStatusLog::create([
            'pedido_id' => $pedido->id,
            'field' => 'repartidor',
            'from' => $repartidorAnterior !== null ? (string) $repartidorAnterior : 'pool',
            'to' => $bloqueado ? 'bloqueado' : 'pool',
            'changed_by' => $changedBy,
            'motivo' => $bloqueado ? 'bloqueado_'.$motivoLog : $motivoLog,
        ]);

        $pedido->refresh();
        broadcast(new DeliveryOrderPoolUpdated($pedido, $bloqueado ? 'bloqueado' : $motivo));

        return $bloqueado ? 'bloqueado' : 'reenviado';
    }
}
