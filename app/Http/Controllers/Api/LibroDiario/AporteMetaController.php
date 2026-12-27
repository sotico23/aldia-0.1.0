<?php

namespace App\Http\Controllers\Api\LibroDiario;

use App\Actions\LibroDiario\EliminarAporteMeta;
use App\Actions\LibroDiario\RegistrarAporteMeta;
use App\Http\Controllers\Controller;
use App\Http\Requests\LibroDiario\StoreAporteMetaRequest;
use App\Http\Resources\LibroDiario\AporteMetaResource;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AporteMetaController extends Controller
{
    public function index(Request $request, MetaFinanciera $meta): AnonymousResourceCollection
    {
        $this->asegurarMetaTenant($request, $meta);

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $porPagina = (int) ($validated['per_page'] ?? 50);
        $ownerId = (int) $request->user()->getOwnerId();

        $paginator = AporteMeta::query()
            ->where('owner_id', $ownerId)
            ->where('meta_id', $meta->id)
            ->with('movimiento')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->withQueryString();

        return AporteMetaResource::collection($paginator)->additional(['status' => 'ok']);
    }

    public function store(
        StoreAporteMetaRequest $request,
        MetaFinanciera $meta,
        RegistrarAporteMeta $registrar,
    ): JsonResponse {
        $this->asegurarMetaTenant($request, $meta);

        $aporte = $registrar->ejecutar($request->user(), $meta, $request->validated());
        $aporte->load('movimiento');

        return (new AporteMetaResource($aporte))
            ->additional([
                'status' => 'ok',
                'message' => 'Aporte registrado correctamente.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(
        Request $request,
        AporteMeta $aporte,
        EliminarAporteMeta $eliminar,
    ): Response {
        abort_unless(
            (int) $aporte->owner_id === (int) $request->user()->getOwnerId(),
            404,
            'Aporte no encontrado.',
        );

        $eliminar->ejecutar($request->user(), $aporte);

        return response()->noContent();
    }

    private function asegurarMetaTenant(Request $request, MetaFinanciera $meta): void
    {
        abort_unless(
            (int) $meta->owner_id === (int) $request->user()->getOwnerId(),
            404,
            'Meta financiera no encontrada.',
        );
    }
}
