<?php

namespace App\Http\Controllers\Backend\LibroDiario;

use App\Exports\LibroDiario\MovimientosFinancierosExport;
use App\Http\Controllers\Controller;
use App\Livewire\LibroDiario\Movimientos\Index as MovimientosIndex;
use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class MovimientoFinancieroController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('libro-diario.movimientos.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(MovimientosIndex::class)();
    }

    public function exportCsv(Request $request)
    {
        $filtros = $this->filtros($request);

        return Excel::download(
            new MovimientosFinancierosExport($filtros),
            'libro_diario_movimientos_'.now()->format('Ymd_His').'.csv',
            ExcelFormat::CSV,
        );
    }

    public function exportExcel(Request $request)
    {
        $filtros = $this->filtros($request);

        return Excel::download(
            new MovimientosFinancierosExport($filtros),
            'libro_diario_movimientos_'.now()->format('Ymd_His').'.xlsx',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function filtros(Request $request): array
    {
        $validated = $request->validate(ReglasLibroDiario::filtrosMovimientos());

        return array_filter([
            'desde' => $validated['desde'] ?? null,
            'hasta' => $validated['hasta'] ?? null,
            'tipo' => $validated['tipo'] ?? null,
            'estado' => $validated['estado'] ?? null,
            'categoria' => $validated['categoria'] ?? null,
            'metodo_pago' => $validated['metodo_pago'] ?? null,
            'search' => $validated['search'] ?? null,
        ], static fn (mixed $valor): bool => $valor !== null && $valor !== '');
    }
}
