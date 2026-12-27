<?php

namespace App\Http\Controllers\Backend\LibroDiario;

use App\Http\Controllers\Controller;
use App\Livewire\LibroDiario\Consejos\Index as ConsejosIndex;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ConsejoController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('libro-diario.consejos.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(ConsejosIndex::class)();
    }
}
