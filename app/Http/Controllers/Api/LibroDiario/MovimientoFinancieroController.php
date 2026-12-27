<?php

namespace App\Http\Controllers\Api\LibroDiario;

use App\Actions\LibroDiario\ActualizarMovimientoFinanciero;
use App\Actions\LibroDiario\CrearMovimientoFinanciero;
use App\Actions\LibroDiario\EliminarMovimientoFinanciero;
use App\Http\Controllers\Controller;
use App\Http\Requests\LibroDiario\StoreMovimientoFinancieroRequest;
use App\Http\Requests\LibroDiario\UpdateMovimientoFinancieroRequest;
use App\Http\Resources\LibroDiario\MovimientoFinancieroResource;
use App\Models\MovimientoFinanciero;
use App\Services\LibroDiario\ResumenMovimientosService;
use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MovimientoFinancieroController extends Controller
{
    public function __construct(private readonly ResumenMovimientosService $resumenes) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(ReglasLibroDiario::filtrosMovimientos());
        $ownerId = (int) $request->user()->getOwnerId();
        $porPagina = (int) ($validated['per_page'] ?? 15);

        $paginator = $this->resumenes
            ->query($ownerId, $validated)
            ->with('aporte')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->withQueryString();

        return MovimientoFinancieroResource::collection($paginator)->additional([
            'status' => 'ok',
            'resumen' => $this->resumenes->resumen($ownerId, $validated),
        ]);
    }

    public function store(
        StoreMovimientoFinancieroRequest $request,
        CrearMovimientoFinanciero $crear,
    ): JsonResponse {
        $movimiento = $crear->ejecutar($request->user(), $request->validated());
        $movimiento->load('aporte');

        return (new MovimientoFinancieroResource($movimiento))
            ->additional([
                'status' => 'ok',
                'message' => 'Movimiento financiero creado correctamente.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, MovimientoFinanciero $movimiento): MovimientoFinancieroResource
    {
        $this->asegurarTenant($request, $movimiento);
        $movimiento->load('aporte');

        return (new MovimientoFinancieroResource($movimiento))->additional(['status' => 'ok']);
    }

    public function update(
        UpdateMovimientoFinancieroRequest $request,
        MovimientoFinanciero $movimiento,
        ActualizarMovimientoFinanciero $actualizar,
    ): MovimientoFinancieroResource {
        $this->asegurarTenant($request, $movimiento);

        $actualizado = $actualizar->ejecutar($request->user(), $movimiento, $request->validated());
        $actualizado->load('aporte');

        return (new MovimientoFinancieroResource($actualizado))->additional([
            'status' => 'ok',
            'message' => 'Movimiento financiero actualizado correctamente.',
        ]);
    }

    public function destroy(
        Request $request,
        MovimientoFinanciero $movimiento,
        EliminarMovimientoFinanciero $eliminar,
    ): Response {
        $this->asegurarTenant($request, $movimiento);

        $eliminar->ejecutar($request->user(), $movimiento);

        return response()->noContent();
    }

    private function asegurarTenant(Request $request, MovimientoFinanciero $movimiento): void
    {
        abort_unless(
            (int) $movimiento->owner_id === (int) $request->user()->getOwnerId(),
            404,
            'Movimiento financiero no encontrado.',
        );
    }
}
