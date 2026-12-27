<?php

namespace App\Http\Controllers\Api\LibroDiario;

use App\Actions\LibroDiario\ActualizarMetaFinanciera;
use App\Actions\LibroDiario\CrearMetaFinanciera;
use App\Actions\LibroDiario\EliminarMetaFinanciera;
use App\Http\Controllers\Controller;
use App\Http\Requests\LibroDiario\StoreMetaFinancieraRequest;
use App\Http\Requests\LibroDiario\UpdateMetaFinancieraRequest;
use App\Http\Resources\LibroDiario\MetaFinancieraResource;
use App\Models\MetaFinanciera;
use App\Services\LibroDiario\CalcularProgresoMeta;
use App\Services\LibroDiario\ReporteLibroDiarioService;
use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MetaFinancieraController extends Controller
{
    public function __construct(
        private readonly CalcularProgresoMeta $progreso,
        private readonly ReporteLibroDiarioService $reportes,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(ReglasLibroDiario::filtrosMetas());
        $ownerId = (int) $request->user()->getOwnerId();
        $porPagina = (int) ($validated['per_page'] ?? 15);
        $pagina = isset($validated['page']) ? (int) $validated['page'] : null;

        $paginator = $this->progreso->listar($ownerId, $validated, $porPagina, $pagina)
            ->withQueryString()
            ->through(fn (array $item): MetaFinanciera => $item['meta']);

        return MetaFinancieraResource::collection($paginator)->additional([
            'status' => 'ok',
            'resumen' => $this->reportes->progresoMetas($ownerId)['resumen'],
        ]);
    }

    public function store(StoreMetaFinancieraRequest $request, CrearMetaFinanciera $crear): JsonResponse
    {
        $meta = $crear->ejecutar($request->user(), $request->validated());
        $meta->load('aportes');

        return (new MetaFinancieraResource($meta))
            ->additional([
                'status' => 'ok',
                'message' => 'Meta financiera creada correctamente.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, MetaFinanciera $meta): MetaFinancieraResource
    {
        $this->asegurarTenant($request, $meta);
        $meta->load('aportes');

        return (new MetaFinancieraResource($meta))->additional(['status' => 'ok']);
    }

    public function update(
        UpdateMetaFinancieraRequest $request,
        MetaFinanciera $meta,
        ActualizarMetaFinanciera $actualizar,
    ): MetaFinancieraResource {
        $this->asegurarTenant($request, $meta);

        $actualizada = $actualizar->ejecutar($request->user(), $meta, $request->validated());
        $actualizada->load('aportes');

        return (new MetaFinancieraResource($actualizada))->additional([
            'status' => 'ok',
            'message' => 'Meta financiera actualizada correctamente.',
        ]);
    }

    public function destroy(
        Request $request,
        MetaFinanciera $meta,
        EliminarMetaFinanciera $eliminar,
    ): Response {
        $this->asegurarTenant($request, $meta);

        $eliminar->ejecutar($request->user(), $meta);

        return response()->noContent();
    }

    private function asegurarTenant(Request $request, MetaFinanciera $meta): void
    {
        abort_unless(
            (int) $meta->owner_id === (int) $request->user()->getOwnerId(),
            404,
            'Meta financiera no encontrada.',
        );
    }
}
