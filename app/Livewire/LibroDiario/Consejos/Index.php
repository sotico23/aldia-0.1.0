<?php

namespace App\Livewire\LibroDiario\Consejos;

use App\Services\LibroDiario\GenerarConsejosAdministracion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Consejos de Administración · Libro Diario')]
class Index extends Component
{
    public function boot(): void
    {
        Gate::authorize('libro-diario.consejos.viewAny');
    }

    public function render(): View
    {
        $resultado = app(GenerarConsejosAdministracion::class)
            ->generar((int) auth()->user()->getOwnerId());

        return view('livewire.libro-diario.consejos.index', [
            'resultado' => $resultado,
        ])->layout('components.app-layout', [
            'title' => 'Consejos de Administración · Libro Diario',
            'breadcrumbs' => [
                ['title' => 'Libro Diario', 'href' => route('libro-diario.consejos.index')],
                ['title' => 'Consejos de Administración', 'href' => route('libro-diario.consejos.index')],
            ],
        ]);
    }
}
