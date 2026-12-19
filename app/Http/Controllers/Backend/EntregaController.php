<?php

namespace App\Http\Controllers\Backend;

use App\Events\EntregaAsignadaRepartidor;
use App\Events\EntregaDisponiblePool;
use App\Exports\EntregasExport;
use App\Http\Controllers\Controller;
use App\Imports\EntregasImport;
use App\Models\Cliente;
use App\Models\Conductor;
use App\Models\DeliveryRate;
use App\Models\Entrega;
use App\Models\GrupoTrabajo;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\Vehiculo;
use App\Models\Venta;
use App\Scopes\OwnerScope;
use App\Services\DeliveryHistoryService;
use App\Services\DeliveryStatsService;
use App\Services\EntregaPedidoService;
use App\Services\PedidoPoolService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EntregaController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:flota.entregas.create', only: ['create', 'store']),
            new Middleware('permission:flota.entregas.edit', only: ['edit', 'update']),
            new Middleware('permission:flota.entregas.delete', only: ['destroy']),
            new Middleware('permission:flota.entregas.export', only: ['exportCsv', 'exportExcel']),
            new Middleware('permission:flota.entregas.import', only: ['importCsv', 'importExcel']),
        ];
    }

    public function __construct(protected DeliveryStatsService $statsService) {}

    public function index(Request $request): Response
    {
        $ownerId = Auth::user()->getOwnerId();

        $query = Entrega::where('owner_id', $ownerId)
            ->with(['items.producto', 'venta', 'conductor', 'vehiculo']);

        if ($request->filled('conductor_id')) {
            $query->where('conductor_id', $request->input('conductor_id'));
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        $entregas = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        $vehiculos = Vehiculo::where('owner_id', $ownerId)->orderBy('marca')->get();
        $conductores = Conductor::where('owner_id', $ownerId)->orderBy('nombre')->get(['id', 'nombre']);
        $clientes = Cliente::where('owner_id', $ownerId)->orderBy('nombre')->get();

        $ventas = Venta::where('owner_id', $ownerId)
            ->whereIn('estado', Venta::ESTADOS_PARA_ENTREGA)
            ->whereDoesntHave('entrega')
            ->with(['detalleVentas.producto', 'cliente'])
            ->orderBy('created_at', 'desc')
            ->get();

        $gruposTrabajo = GrupoTrabajo::where('owner_id', $ownerId)
            ->where('estado', 'activo')
            ->with(['conductores', 'miembros'])
            ->orderBy('nombre')
            ->get();

        $repartidores = $this->repartidoresDisponibles($ownerId);

        $driverId = $request->input('conductor_id');
        $stats = $this->statsService->getDriverStats($ownerId, $driverId);

        return Inertia::render('Backend/Entregas/Index', [
            'entregas' => $entregas,
            'initial_tab' => $request->routeIs('entregas.registro') ? 'history' : ($request->input('tab') === 'pool' ? 'pool' : 'deliveries'),
            'pool_offers' => fn () => app(PedidoPoolService::class)->offersForOwner($ownerId, (string) $request->string('pool_search')->trim()->substr(0, 120)),
            'delivery_history' => fn () => app(DeliveryHistoryService::class)->paginateForOwner($ownerId),
            'delivery_rates' => DeliveryRate::where('owner_id', $ownerId)
                ->orderByDesc('id')
                ->get()
                ->map(fn (DeliveryRate $rate) => [
                    'id' => $rate->id,
                    'calculation_type' => $rate->calculation_type,
                    'commune' => $rate->commune,
                    'km_from' => $rate->km_from === null ? null : (float) $rate->km_from,
                    'km_to' => $rate->km_to === null ? null : (float) $rate->km_to,
                    'cost' => (float) $rate->cost,
                    'is_active' => $rate->is_active,
                ]),
            'vehiculos' => $vehiculos,
            'conductores' => $conductores,
            'repartidores' => $repartidores,
            'clientes' => $clientes,
            'ventas' => $ventas,
            'venta_inicial_id' => $request->integer('venta_id') ?: null,
            'grupos_trabajo' => $gruposTrabajo,
            'stats' => $stats,
            'filters' => $request->only(['conductor_id', 'estado']),
        ]);
    }

    public function repartidoresDisponibles(int $ownerId): array
    {
        // ── Repartidores unificados para asignación de entregas ──
        // a) Repartidores empleados (internos) con cargo 'repartidor' y estado activo
        $repartidoresInternos = Repartidor::where('owner_id', $ownerId)
            ->where('driver_type', Repartidor::TYPE_EMPLOYEE)
            ->where('estado', 'disponible')
            ->where('approval_status', Repartidor::APPROVAL_APPROVED)
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->whereNull('banned_at'))
            ->with('user:id,name')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'nombre' => $r->user?->name ?? 'Sin nombre',
                'tipo' => 'interno',
                'cargo' => 'repartidor',
                'estado' => $r->estado,
            ]);

        // b) Freelancers aprobados y disponibles
        $repartidoresFreelancers = Repartidor::where('owner_id', $ownerId)
            ->where('driver_type', Repartidor::TYPE_FREELANCER)
            ->where('approval_status', Repartidor::APPROVAL_APPROVED)
            ->where('estado', 'disponible')
            ->with('user:id,name')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'nombre' => $r->user?->name ?? 'Sin nombre',
                'tipo' => 'freelancer',
                'cargo' => 'repartidor',
                'estado' => $r->estado,
            ]);

        return $repartidoresInternos->toBase()
            ->concat($repartidoresFreelancers)
            ->values()
            ->all();
    }

    public function deliveryHistory(Request $request): Response
    {
        return $this->index($request);
    }

    public function evidencePhoto(Request $request, Entrega $entrega): StreamedResponse
    {
        abort_unless((int) $entrega->owner_id === $request->user()->getOwnerId(), 403);
        $pedido = $entrega->pedido()->where('owner_id', $entrega->owner_id)->firstOrFail();
        abort_unless($pedido->delivery_photo_path && Storage::disk('local')->exists($pedido->delivery_photo_path), 404);

        return Storage::disk('local')->response($pedido->delivery_photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->crearEntrega($request);

        return redirect()->route('entregas.index');
    }

    public function crearEntrega(Request $request, ?Pedido $pedidoOrigen = null): Entrega
    {
        $validated = $request->validate([
            'venta_id' => 'nullable|integer|exists:ventas,id',
            'grupo_trabajo_id' => 'nullable|integer|exists:grupo_trabajos,id',
            'vehiculo_id' => 'nullable|integer|exists:vehiculos,id',
            'conductor_id' => 'nullable|integer|exists:conductores,id',
            'repartidor_id' => 'nullable|integer|exists:repartidores,id',
            'estado_asignacion' => ['required', 'string', 'in:asignado,interno,libre'],
            'ganancia_repartidor' => 'exclude_unless:estado_asignacion,libre|nullable|integer|min:1|max:99999999',
            'cliente' => 'nullable|string|max:255',
            'direccion' => 'nullable|string',
            'fecha_entrega' => 'nullable|date',
            'estado' => 'required|string|max:50',
            'notas' => 'nullable|string',
            'descripcion' => 'nullable|string',
            'productos_json' => 'nullable|string',
        ]);

        if ($pedidoOrigen !== null) {
            $datos = $request->validate([
                'estado_asignacion' => 'required|in:asignado,libre',
                'direccion' => 'required|string|max:1000',
                'fecha_entrega' => 'required|date',
                'notas' => 'nullable|string|max:1000',
                'repartidor_id' => 'exclude_unless:estado_asignacion,asignado|required|integer',
                'ganancia_repartidor' => 'exclude_unless:estado_asignacion,libre|required|integer|min:1|max:99999999',
            ], [], ['ganancia_repartidor' => 'pago al repartidor']);

            if (isset($datos['repartidor_id'])
                && ! collect($this->repartidoresDisponibles($pedidoOrigen->owner_id))->contains('id', (int) $datos['repartidor_id'])) {
                throw ValidationException::withMessages(['repartidor_id' => 'El repartidor seleccionado ya no está disponible.']);
            }

            $validated = [...$datos, 'cliente' => $validated['cliente'] ?? $pedidoOrigen->nombre_cliente,
                'notas' => $datos['notas'] ?? null, 'estado' => 'pendiente'];
        }

        // Lógica de modalidad de asignación
        $estadoAsignacion = $validated['estado_asignacion'];
        // Normalizar 'interno' a 'asignado' para consistencia en BD
        if ($estadoAsignacion === 'interno') {
            $estadoAsignacion = 'asignado';
        }

        if ($estadoAsignacion === 'libre') {
            // Bolsa de ofertas: sin asignación fija
            $validated['repartidor_id'] = null;
            $validated['conductor_id'] = null;
        } elseif ($estadoAsignacion === 'asignado') {
            // Asignado: al menos uno de repartidor_id o conductor_id debe estar presente
            if (! $request->filled('repartidor_id') && ! $request->filled('conductor_id')) {
                $validated['repartidor_id'] = null;
                $validated['conductor_id'] = null;
            }
        }

        $validated['estado_asignacion'] = $estadoAsignacion;

        $ownerId = Auth::user()->getOwnerId();
        $validated['owner_id'] = $ownerId;

        $ganancia = isset($validated['ganancia_repartidor']) ? (int) $validated['ganancia_repartidor'] : null;
        unset($validated['ganancia_repartidor']);

        $entrega = DB::transaction(function () use ($validated, $ownerId, $ganancia, $pedidoOrigen): Entrega {
            if ($pedidoOrigen !== null) {
                $pedido = Pedido::query()->where('owner_id', $ownerId)->lockForUpdate()->findOrFail($pedidoOrigen->id);
                $venta = $pedido->ventaMarketplaceRegistrada();
                $ventaId = $venta !== null && (int) $venta->owner_id === $ownerId ? $venta->id : null;
                if (! in_array($pedido->estado, ['pendiente', 'confirmado', 'preparando'], true)
                    || $pedido->repartidor_id !== null || $pedido->hora_aceptado !== null
                    || Entrega::query()->where('owner_id', $ownerId)->where('pedido_id', $pedido->id)->exists()
                    || ($ventaId !== null && Entrega::query()->where('owner_id', $ownerId)->where('venta_id', $ventaId)->exists())) {
                    throw ValidationException::withMessages(['reparto' => 'El pedido ya está asignado, tiene una entrega o no está disponible para reparto.']);
                }

                if ($validated['estado_asignacion'] === 'asignado') {
                    $amount = $pedido->despachoSugerido()['monto'];
                    $pedido->update(['ganancia_repartidor' => $amount > 0 ? $amount : null]);
                }
                $validated['pedido_id'] = $pedido->id;
                $validated['venta_id'] = $ventaId;
                $validated['telefono'] = $pedido->telefono_cliente;
            }

            if ($pedidoOrigen === null && isset($validated['venta_id'])) {
                $venta = Venta::where('owner_id', $ownerId)
                    ->whereIn('estado', Venta::ESTADOS_PARA_ENTREGA)
                    ->lockForUpdate()
                    ->find($validated['venta_id']);

                if (! $venta || $venta->entrega()->exists()) {
                    throw ValidationException::withMessages([
                        'venta_id' => 'La venta seleccionada no está disponible para una nueva entrega.',
                    ]);
                }

                $pedido = $venta->pedidoOrigen();
                if ($pedido !== null && (int) $pedido->owner_id === $ownerId) {
                    $pedido = Pedido::query()->where('owner_id', $ownerId)->lockForUpdate()->findOrFail($pedido->id);
                    if ($pedido->repartoRegistrado() || Entrega::query()->where('owner_id', $ownerId)->where('pedido_id', $pedido->id)->exists()) {
                        throw ValidationException::withMessages(['venta_id' => 'El pedido de esta venta ya está en reparto.']);
                    }
                }
            }

            $entrega = Entrega::create($validated);
            if (isset($pedido) && $pedidoOrigen !== null) {
                $items = $pedido->items()
                    ->with(['producto' => fn ($query) => $query->withTrashed()])
                    ->whereNotNull('producto_id')
                    ->get();

                $entrega->items()->createMany($items->map(fn ($item): array => [
                    'producto_id' => $item->producto_id,
                    'cantidad_pedida' => $item->cantidad,
                    'unidad_medida' => $item->producto->unidad_medida ?? 'unidad',
                    'owner_id' => $ownerId,
                ])->all());
            } else {
                $this->syncItemsFromVenta($entrega, $ownerId);
            }
            app(EntregaPedidoService::class)->sync($entrega, $ganancia);

            return $entrega->refresh();
        });

        // Emitir evento de entrega disponible en el pool (Bolsa de Ofertas)
        if ($validated['estado_asignacion'] === 'libre') {
            broadcast(new EntregaDisponiblePool($entrega, 'nuevo'));
        }

        // Emitir evento de asignación directa a repartidor (modalidad Interno)
        if ($validated['estado_asignacion'] === 'asignado' && $validated['repartidor_id']) {
            $entrega->load('repartidor.user');
            broadcast(new EntregaAsignadaRepartidor($entrega, 'asignado_directo'));
        }

        return $entrega;
    }

    public function update(Request $request, Entrega $entrega): RedirectResponse
    {
        $validated = $request->validate([
            'venta_id' => 'nullable|integer',
            'grupo_trabajo_id' => 'nullable|integer|exists:grupo_trabajos,id',
            'vehiculo_id' => 'nullable|integer',
            'conductor_id' => 'nullable|integer',
            'repartidor_id' => 'nullable|integer|exists:repartidores,id',
            'estado_asignacion' => ['nullable', 'string', 'in:asignado,interno,libre'],
            'ganancia_repartidor' => 'exclude_unless:estado_asignacion,libre|nullable|integer|min:1|max:99999999',
            'cliente' => 'nullable|string|max:255',
            'direccion' => 'nullable|string',
            'fecha_entrega' => 'nullable|date',
            'estado' => 'required|string|max:50',
            'notas' => 'nullable|string',
            'descripcion' => 'nullable|string',
            'productos_json' => 'nullable|string',
        ]);

        // Lógica de modalidad de asignación
        $estadoAsignacion = $validated['estado_asignacion'] ?? null;
        if ($estadoAsignacion === 'interno') {
            $estadoAsignacion = 'asignado';
        }

        if ($request->filled('estado_asignacion') && $estadoAsignacion === 'libre') {
            $validated['repartidor_id'] = null;
            $validated['conductor_id'] = null;
        } elseif ($request->filled('estado_asignacion') && $estadoAsignacion === 'asignado') {
            if (! $request->filled('repartidor_id') && ! $request->filled('conductor_id')) {
                $validated['repartidor_id'] = null;
                $validated['conductor_id'] = null;
            }
        }

        if ($estadoAsignacion !== null) {
            $validated['estado_asignacion'] = $estadoAsignacion;
        }

        $ganancia = isset($validated['ganancia_repartidor']) ? (int) $validated['ganancia_repartidor'] : null;
        unset($validated['ganancia_repartidor']);

        DB::transaction(function () use ($entrega, $request, $validated, $ganancia): void {
            $entrega->setRawAttributes(Entrega::query()->lockForUpdate()->findOrFail($entrega->id)->getAttributes(), true);
            $estadoAnterior = $entrega->estado;

            if ($ganancia !== null && $entrega->estado_asignacion === 'libre') {
                throw ValidationException::withMessages([
                    'ganancia_repartidor' => 'El pago ya quedó establecido al publicar esta oferta.',
                ]);
            }

            $entrega->update($validated);

            if ($request->filled('venta_id')) {
                $this->syncItemsFromVenta($entrega, $entrega->owner_id);
            }

            if ($estadoAnterior !== $entrega->estado && $entrega->venta) {
                $venta = $entrega->venta;
                $map = [
                    'pendiente' => 'pendiente',
                    'en_ruta' => 'enviado',
                    'entregado' => 'entregado',
                    'cancelado' => 'cancelado',
                ];

                if (isset($map[$entrega->estado]) && str_starts_with($venta->numero, 'PEDIDO-')) {
                    $numeroPedido = substr($venta->numero, 7);
                    $pedido = Pedido::withoutGlobalScope(OwnerScope::class)
                        ->where('numero_pedido', $numeroPedido)
                        ->where('owner_id', $venta->owner_id)
                        ->first();

                    if ($pedido) {
                        $pedido->update(['estado' => $map[$entrega->estado]]);
                    }
                }
            }
            app(EntregaPedidoService::class)->sync($entrega, $ganancia);
        });
        $entrega->refresh();

        // Emitir evento de entrega disponible en el pool (Bolsa de Ofertas)
        // cuando se cambia a modo libre en una actualización
        if ($request->filled('estado_asignacion') && $validated['estado_asignacion'] === 'libre' && $entrega->pedido()->disponibleEnPool()->exists()) {
            $entrega->refresh();
            broadcast(new EntregaDisponiblePool($entrega, 'liberado'));
        }

        // Emitir evento de asignación directa a repartidor (modalidad Interno)
        if ($request->filled('estado_asignacion') && $estadoAsignacion === 'asignado' && $validated['repartidor_id']) {
            $entrega->load('repartidor.user');
            broadcast(new EntregaAsignadaRepartidor($entrega, 'actualizado_directo'));
        }

        return redirect()->route('entregas.index');
    }

    public function destroy(Entrega $entrega): RedirectResponse
    {
        $entrega->pedido?->update(['estado' => 'cancelado', 'pool_bloqueado' => true]);
        $entrega->delete();

        return redirect()->route('entregas.index');
    }

    public function exportCsv(Request $request)
    {
        return Excel::download(new EntregasExport, 'entregas_'.now()->format('Ymd_His').'.csv', \Maatwebsite\Excel\Excel::CSV);
    }

    public function exportExcel(Request $request)
    {
        return Excel::download(new EntregasExport, 'entregas_'.now()->format('Ymd_His').'.xlsx');
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'archivo' => 'required|file|mimes:csv,txt,xlsx,xls',
        ]);

        try {
            Excel::import(new EntregasImport, $request->file('archivo'));

            return redirect()->back()->with('success', 'Entregas importadas correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al importar: '.$e->getMessage());
        }
    }

    public function importExcel(Request $request): RedirectResponse
    {
        return $this->importCsv($request);
    }

    private function syncItemsFromVenta(Entrega $entrega, int $ownerId): void
    {
        if (! $entrega->venta_id) {
            return;
        }

        $venta = Venta::with('detalleVentas.producto')->find($entrega->venta_id);
        if (! $venta) {
            return;
        }

        // Delete existing items to re-sync
        $entrega->items()->delete();

        foreach ($venta->detalleVentas as $detalle) {
            if (! $detalle->producto) {
                continue;
            }

            $totals = $this->statsService->calculateItemTotals($detalle->producto_id, (float) $detalle->cantidad);

            $entrega->items()->create([
                'producto_id' => $detalle->producto_id,
                'cantidad_pedida' => $detalle->cantidad,
                'cantidad_entregada' => $detalle->cantidad,
                'unidad_medida' => $detalle->producto->unidad_medida ?? 'unidad',
                'subtotal_metrica' => ($totals['kg'] > 0) ? $totals['kg'] : $totals['litros'],
                'unidades_totales' => $totals['unidades'],
                'owner_id' => $ownerId,
            ]);
        }
    }
}
