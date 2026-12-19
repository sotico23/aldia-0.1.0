<?php

namespace App\Http\Controllers\Backend;

use App\Events\DeliveryOrderPoolUpdated;
use App\Http\Controllers\Controller;
use App\Models\DriverOrderOffer;
use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Services\PedidoPoolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoolOfertaController extends Controller
{
    public function update(Request $request, int $pedido): RedirectResponse
    {
        $data = $request->validate([
            'direccion' => ['required', 'string', 'max:255'],
            'notas' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $pedido, $data): void {
            $order = $this->pending($request, $pedido);
            $order->update(['direccion_cliente' => $data['direccion'], 'notas' => $data['notas'] ?? null]);
            $order->entrega()->where('owner_id', $order->owner_id)->update(['direccion' => $data['direccion'], 'notas' => $data['notas'] ?? null]);
        }, 3);

        return back();
    }

    public function resend(Request $request, int $pedido): RedirectResponse
    {
        $price = (int) $request->validate(['ganancia_repartidor' => ['required', 'integer', 'min:1', 'max:99999999']])['ganancia_repartidor'];

        $order = DB::transaction(function () use ($request, $pedido, $price): Pedido {
            $order = $this->pending($request, $pedido);
            $previous = PedidoPoolService::offerAmount($order);
            if ($price <= $previous) {
                throw ValidationException::withMessages(['ganancia_repartidor' => 'El pago debe superar $'.number_format($previous, 0, ',', '.').'.']);
            }

            $order->update([
                'ganancia_repartidor' => $price,
                'pool_bloqueado' => false,
                'pool_visible_at' => null,
                'pool_entrada_at' => now(),
                'pool_reenvios' => $order->pool_reenvios + 1,
            ]);
            $this->offers($order)->update(['ganancia_estimada' => $price]);
            $this->log($order, $request, (string) $previous, (string) $price, 'mejora_manual');

            return $order->refresh();
        }, 3);
        broadcast(new DeliveryOrderPoolUpdated($order, 'reenviado'));

        return back();
    }

    public function destroy(Request $request, int $pedido): RedirectResponse
    {
        DB::transaction(function () use ($request, $pedido): void {
            $order = $this->pending($request, $pedido);
            $order->update(['pool_bloqueado' => true, 'pool_visible_at' => null]);
            $this->offers($order)->update(['status' => DriverOrderOffer::STATUS_CANCELLED, 'responded_at' => now()]);
            $this->log($order, $request, 'pool', 'bloqueado', 'retiro_manual');
        }, 3);

        return back();
    }

    private function pending(Request $request, int $id): Pedido
    {
        $order = Pedido::query()->where('owner_id', $request->user()->getOwnerId())
            ->whereNotNull('pool_entrada_at')->lockForUpdate()->findOrFail($id);
        if (! PedidoPoolService::canManageOffer($order)) {
            throw ValidationException::withMessages(['oferta' => 'La oferta ya fue aceptada o cerrada. Actualiza el listado.']);
        }

        return $order;
    }

    private function offers(Pedido $order): Builder
    {
        return DriverOrderOffer::query()->where('owner_id', $order->owner_id)->where('pedido_id', $order->id)->where('status', DriverOrderOffer::STATUS_PENDING);
    }

    private function log(Pedido $order, Request $request, string $from, string $to, string $reason): void
    {
        PedidoStatusLog::create(['pedido_id' => $order->id, 'field' => $reason === 'mejora_manual' ? 'ganancia_repartidor' : 'repartidor', 'from' => $from, 'to' => $to, 'changed_by' => $request->user()->id, 'motivo' => $reason]);
    }
}
