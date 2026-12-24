<?php

namespace App\Http\Controllers\Backend;

use App\Exports\BomsExport;
use App\Http\Controllers\Controller;
use App\Imports\BomsImport;
use App\Livewire\Boms\Index as BomsIndex;
use App\Models\Bom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class BomController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:mrp.boms.create', only: ['create', 'store']),
            new Middleware('permission:mrp.boms.edit', only: ['edit', 'update']),
            new Middleware('permission:mrp.boms.delete', only: ['destroy']),
            new Middleware('permission:mrp.boms.export', only: ['exportCsv', 'exportExcel']),
            new Middleware('permission:mrp.boms.import', only: ['importCsv', 'importExcel']),
        ];
    }

    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('boms.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(BomsIndex::class)();
    }

    public function store(Request $request): RedirectResponse
    {
        $this->crearBom($request);

        return redirect()->route('boms.index')->with('success', 'Composición creada correctamente.');
    }

    public function crearBom(Request $request): Bom
    {
        $validated = $request->validate($this->reglasBom());
        $validated['owner_id'] = Auth::user()->getOwnerId();

        return Bom::create($validated);
    }

    /** @return array<string, mixed> */
    private function reglasBom(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'producto_final' => 'nullable|string|max:255',
            'cantidad' => 'nullable|integer|min:1',
            'materiales' => 'nullable|array',
            'materiales.*.producto_id' => 'nullable|integer',
            'materiales.*.nombre' => 'required|string|max:255',
            'materiales.*.base_cantidad' => 'nullable|numeric|min:0',
            'materiales.*.base_unidad' => 'nullable|string|max:50',
            'materiales.*.base_costo' => 'nullable|numeric|min:0',
            'materiales.*.cantidad' => 'required|numeric|min:0',
            'materiales.*.unidad' => 'nullable|string|max:50',
            'materiales.*.costo_unitario' => 'nullable|numeric|min:0',
            'materiales.*.costo_total' => 'nullable|numeric|min:0',
            'materiales.*.x' => 'nullable|integer|min:0',
            'materiales.*.y' => 'nullable|integer|min:0',
            'activo' => 'boolean',
            'notas' => 'nullable|string',
            'tipo' => 'nullable|string|in:bom,recipe,kit,formula,custom|max:50',
        ];
    }

    public function update(Request $request, Bom $bom): RedirectResponse
    {
        $this->actualizarBom($request, $bom);

        return redirect()->route('boms.index')->with('success', 'Composición actualizada correctamente.');
    }

    public function actualizarBom(Request $request, Bom $bom): void
    {
        if ($bom->owner_id !== Auth::user()->getOwnerId()) {
            abort(403, 'No tienes permiso para editar esta composición.');
        }

        $validated = $request->validate($this->reglasBom());
        $bom->update($validated);
    }

    public function destroy(Bom $bom): RedirectResponse
    {
        $this->eliminarBom($bom);

        return redirect()->route('boms.index')->with('success', 'Composición eliminada correctamente.');
    }

    public function eliminarBom(Bom $bom): void
    {
        if ($bom->owner_id !== Auth::user()->getOwnerId()) {
            abort(403, 'No tienes permiso para eliminar esta composición.');
        }

        $bom->delete();
    }

    public function exportCsv(Request $request)
    {
        $filtros = $this->filtrosExportacion($request);

        return Excel::download(
            new BomsExport($filtros),
            'composiciones_'.now()->format('Ymd_His').'.csv',
            \Maatwebsite\Excel\Excel::CSV,
        );
    }

    public function exportExcel(Request $request)
    {
        $filtros = $this->filtrosExportacion($request);

        return Excel::download(
            new BomsExport($filtros),
            'composiciones_'.now()->format('Ymd_His').'.xlsx',
        );
    }

    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'archivo' => 'required|file|mimes:csv,txt,xlsx,xls|max:12288',
        ]);

        try {
            Excel::import(new BomsImport, $request->file('archivo'));

            return redirect()->back()->with('success', 'Composiciones importadas correctamente.');
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->back()->with('error', 'Error al importar: '.$exception->getMessage());
        }
    }

    public function importExcel(Request $request): RedirectResponse
    {
        return $this->importCsv($request);
    }

    /** @return array<string, mixed> */
    private function filtrosExportacion(Request $request): array
    {
        return $request->only(['search', 'tipo', 'activo']);
    }
}
