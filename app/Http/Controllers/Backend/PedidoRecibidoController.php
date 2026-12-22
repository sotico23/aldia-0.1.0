<?php

namespace App\Http\Controllers\Backend;

use App\Events\OrderStatusChanged;
use App\Exceptions\StockInsufficientException;
use App\Helpers\NotificationHelper;
use App\Helpers\SearchHelper;
use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\ActualizacionEstadoPedidoNotification;
use App\Services\UserPushNotificationService;
use App\Traits\ErpSyncTrait;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PedidoRecibidoController extends Controller
{
    use AuthorizesRequests, ErpSyncTrait;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Pedido::class);

        $userId = Auth::id();
        $query = Pedido::query()
            ->with(['cliente', 'items', 'conversacion'])
            ->where('user_id', $userId);

        if ($request->filled('search')) {
            $search = SearchHelper::escapeLike($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('numero_pedido', 'like', "%{$search}%")
                    ->orWhere('nombre_cliente', 'like', "%{$search}%")
                    ->orWhereHas('cliente', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('estado') && $request->input('estado') !== 'all') {
            $query->where('estado', $request->input('estado'));
        }

        if ($request->filled('fechaDesde')) {
            $query->whereDate('created_at', '>=', $request->input('fechaDesde'));
        }

        if ($request->filled('fechaHasta')) {
            $query->whereDate('created_at', '<=', $request->input('fechaHasta'));
        }

        $pedidosEnProceso = (clone $query)
            ->whereIn('estado', ['pendiente', 'confirmado', 'preparando'])
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'page_proceso')
            ->withQueryString();

        $pedidosFinalizados = (clone $query)
            ->whereIn('estado', ['enviado', 'entregado', 'cancelado'])
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'page_finalizados')
            ->withQueryString();

        return Inertia::render('Backend/PedidosRecibidos/Index', [
            'pedidosEnProceso' => $pedidosEnProceso,
            'pedidosFinalizados' => $pedidosFinalizados,
            'filtros' => $request->only(['search', 'estado', 'fechaDesde', 'fechaHasta']),
        ]);
    }

    public function show(Request $request, Pedido $pedido, EntregaController $entregas): Response
    {
        $this->authorize('view', $pedido);

        $pedido->ensureOrderConversation();
        $pedido->load('items', 'cliente', 'conversacion.mensajes.sender');

        $actor = $request->user();
        $venta = $pedido->ventaMarketplaceRegistrada();
        $canDispatch = $actor->getOwnerId() === (int) $pedido->owner_id
            && $actor->can('update', $pedido)
            && $actor->can('flota.entregas.create');

        return Inertia::render('Backend/PedidosRecibidos/Show', [
            'pedido' => $pedido,
            'ventaRegistrada' => $pedido->erp_synced_at !== null || $venta !== null,
            'puedeGenerarVenta' => $actor->can('generarVenta', $pedido),
            'reparto' => [
                'permitido' => $canDispatch,
                'despacho' => $canDispatch ? $pedido->despachoSugerido() : null,
                'registrado' => $pedido->repartidor_id !== null || $pedido->hora_aceptado !== null
                    || Entrega::query()->where('owner_id', $pedido->owner_id)->where('pedido_id', $pedido->id)->exists()
                    || ($venta !== null && (int) $venta->owner_id === (int) $pedido->owner_id && $venta->entrega()->exists()),
                'fecha' => now()->toDateString(),
                'repartidores' => $canDispatch ? $entregas->repartidoresDisponibles($pedido->owner_id) : [],
            ],
        ]);
    }

    public function enviarReparto(Request $request, Pedido $pedido, EntregaController $entregas): RedirectResponse
    {
        $this->authorize('update', $pedido);
        abort_unless($request->user()->getOwnerId() === (int) $pedido->owner_id
            && $request->user()->can('flota.entregas.create'), 403);

        $entregas->crearEntrega($request, $pedido);

        return to_route('pedidos-recibidos.show', $pedido)->with('success', 'Pedido enviado a reparto.');
    }

    public function export(Request $request)
    {
        $userId = Auth::id();
        $query = Pedido::query()
            ->with(['cliente', 'items'])
            ->where('user_id', $userId);

        if ($request->filled('search')) {
            $search = SearchHelper::escapeLike($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('numero_pedido', 'like', "%{$search}%")
                    ->orWhere('nombre_cliente', 'like', "%{$search}%");
            });
        }

        if ($request->filled('estado') && $request->input('estado') !== 'all') {
            $query->where('estado', $request->input('estado'));
        }

        $pedidos = $query->orderBy('created_at', 'desc')->get();

        $format = $request->input('format', 'csv');

        $filename = 'pedidos_recibidos_'.date('Y-m-d_His');

        if ($format === 'excel') {
            $headers = ['N° Pedido', 'Fecha', 'Cliente', 'Teléfono', 'Dirección', 'Total', 'Estado'];
            $rows = $pedidos->map(function ($p) {
                return [
                    $p->numero_pedido,
                    $p->created_at->format('Y-m-d H:i'),
                    $p->nombre_cliente,
                    $p->telefono_cliente ?? '',
                    $p->direccion_cliente ?? '',
                    $p->total,
                    $p->estado,
                ];
            });

            return response()->streamDownload(function () use ($headers, $rows) {
                $handle = fopen('php://output', 'w');
                fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
                fputcsv($handle, $headers, ';');
                foreach ($rows as $row) {
                    fputcsv($handle, $row, ';');
                }
                fclose($handle);
            }, $filename.'.csv', ['Content-Type' => 'text/csv']);
        }

        $headers = ['N° Pedido', 'Fecha', 'Cliente', 'Teléfono', 'Dirección', 'Total', 'Estado'];
        $rows = $pedidos->map(function ($p) {
            return [
                $p->numero_pedido,
                $p->created_at->format('Y-m-d H:i'),
                $p->nombre_cliente,
                $p->telefono_cliente ?? '',
                $p->direccion_cliente ?? '',
                $p->total,
                $p->estado,
            ];
        });

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ';');
            }
            fclose($handle);
        }, $filename.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function actualizarEstado(Request $request, Pedido $pedido, UserPushNotificationService $push): RedirectResponse
    {
        $this->authorize('update', $pedido);

        $validated = $request->validate([
            'estado' => 'required|in:pendiente,confirmado,preparando,enviado,entregado,cancelado',
            'ganancia_repartidor' => 'prohibited',
        ]);

        $estadoAnterior = DB::transaction(function () use ($pedido, $validated): string {
            $pedido->setRawAttributes(Pedido::query()->lockForUpdate()->findOrFail($pedido->id)->getAttributes(), true);
            $estadoAnterior = $pedido->estado;

            if ($pedido->pool_entrada_at === null && $pedido->repartidor_id === null && $pedido->hora_aceptado === null) {
                $pedido->pool_bloqueado = true;
            }

            $pedido->estado = $validated['estado'];
            $pedido->save();

            return $estadoAnterior;
        });

        if ($estadoAnterior !== $validated['estado']) {
            event(new OrderStatusChanged($pedido, $estadoAnterior, $validated['estado']));

            $cliente = User::find($pedido->cliente_id);
            if ($cliente) {
                $mensajeAdicional = match ($validated['estado']) {
                    'confirmado' => 'Tu pedido ha sido confirmado y está siendo preparado.',
                    'preparando' => 'Tu pedido está en preparación. Te avisaremos cuando esté listo para envío.',
                    'enviado' => 'Tu pedido ha sido enviado. Podrás rastrear tu entrega pronto.',
                    'entregado' => 'Tu pedido ha sido entregado. ¡Gracias por tu compra!',
                    'cancelado' => 'Tu pedido ha sido cancelado. Contacta al vendedor para más información.',
                    default => null,
                };

                NotificationHelper::send($cliente, new ActualizacionEstadoPedidoNotification(
                    $pedido,
                    $estadoAnterior,
                    $validated['estado'],
                    $mensajeAdicional
                ));

                $labels = [
                    'confirmado' => 'Confirmado',
                    'preparando' => 'En preparación',
                    'enviado' => 'Enviado',
                    'entregado' => 'Entregado',
                    'cancelado' => 'Cancelado',
                    'pendiente' => 'Pendiente',
                ];
                $push->queue(
                    $cliente,
                    'Pedido #'.$pedido->numero_pedido.' actualizado',
                    'Tu pedido ahora está: '.($labels[$validated['estado']] ?? $validated['estado']),
                    [
                        'type' => 'actualizacion_pedido',
                        'order_id' => $pedido->id,
                        'status' => $validated['estado'],
                        'link' => url('/pedidos/'.$pedido->id),
                    ],
                );
            }
        }

        return redirect()->back()->with('success', 'Estado del pedido actualizado correctamente.');
    }

    public function generarVenta(Pedido $pedido): RedirectResponse
    {
        $this->authorize('generarVenta', $pedido);

        try {
            $venta = $this->syncPedidoToErp($pedido);
        } catch (StockInsufficientException $exception) {
            return back()->withErrors(['venta' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            Log::error('Error generando venta desde pedido #'.$pedido->id, [
                'pedido_id' => $pedido->id,
                'numero_pedido' => $pedido->numero_pedido,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);

            return back()->withErrors(['venta' => 'No se pudo generar la venta. Inténtelo de nuevo o contacte al administrador.']);
        }

        if (! $venta) {
            return back()->withErrors(['venta' => 'El pedido no está disponible para generar una venta.']);
        }

        return redirect()->route('ventas.index')->with('success', "Venta {$venta->numero} registrada.");
    }
}
