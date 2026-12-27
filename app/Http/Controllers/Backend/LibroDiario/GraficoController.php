<?php

namespace App\Http\Controllers\Backend\LibroDiario;

use App\Http\Controllers\Controller;
use App\Livewire\LibroDiario\Graficos\Index as GraficosIndex;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class GraficoController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('libro-diario.graficos.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(GraficosIndex::class)();
    }
}
