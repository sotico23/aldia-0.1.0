<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Livewire\Boms\Index as BomsIndex;
use App\Models\Bom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class BomController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:mrp.boms.create', only: ['create', 'store']),
            new Middleware('permission:mrp.boms.edit', only: ['edit', 'update']),
            new Middleware('permission:mrp.boms.delete', only: ['destroy']),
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
        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'producto_final' => 'nullable|string|max:255',
            'cantidad' => 'nullable|integer|min:1',
            'materiales' => 'nullable|array',
            'materiales.*.nombre' => 'required|string|max:255',
            'materiales.*.cantidad' => 'required|numeric|min:0',
            'materiales.*.unidad' => 'nullable|string|max:50',
            'materiales.*.costo_unitario' => 'nullable|numeric|min:0',
            'materiales.*.costo_total' => 'nullable|numeric|min:0',
            'activo' => 'boolean',
            'notas' => 'nullable|string',
            'tipo' => 'nullable|string|in:bom,recipe,kit,formula,custom|max:50',
        ]);
        $validated['owner_id'] = Auth::user()->getOwnerId();

        return Bom::create($validated);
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

        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'producto_final' => 'nullable|string|max:255',
            'cantidad' => 'nullable|integer|min:1',
            'materiales' => 'nullable|array',
            'materiales.*.nombre' => 'required|string|max:255',
            'materiales.*.cantidad' => 'required|numeric|min:0',
            'materiales.*.unidad' => 'nullable|string|max:50',
            'materiales.*.costo_unitario' => 'nullable|numeric|min:0',
            'materiales.*.costo_total' => 'nullable|numeric|min:0',
            'activo' => 'boolean',
            'notas' => 'nullable|string',
            'tipo' => 'nullable|string|in:bom,recipe,kit,formula,custom|max:50',
        ]);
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
}
