<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\RepartidorRevisiones;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Servidor de la vista Livewire de revisión de repartidores.
 *
 * El layout de la aplicación es híbrido (sidebar Blade + contenido Inertia),
 * por lo que un clic desde el menú llega con el header X-Inertia. En ese caso
 * hay que forzar una navegación completa: el componente Livewire devuelve HTML
 * y Inertia espera JSON, lo que producía "Inertia Invalid Response" (500).
 */
class RepartidorRevisionesController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('admin.repartidores.revision'));
        }

        config(['livewire.csp_safe' => true]);

        return app(RepartidorRevisiones::class)();
    }
}
