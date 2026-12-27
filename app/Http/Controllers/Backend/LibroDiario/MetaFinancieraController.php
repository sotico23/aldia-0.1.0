<?php

namespace App\Http\Controllers\Backend\LibroDiario;

use App\Http\Controllers\Controller;
use App\Livewire\LibroDiario\Metas\Index as MetasIndex;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class MetaFinancieraController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('libro-diario.metas.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(MetasIndex::class)();
    }
}
