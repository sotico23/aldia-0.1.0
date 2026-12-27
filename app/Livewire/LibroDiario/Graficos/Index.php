<?php

namespace App\Livewire\LibroDiario\Graficos;

use App\Services\LibroDiario\ReporteLibroDiarioService;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Gráficos y Reportes · Libro Diario')]
class Index extends Component
{
    public string $desde = '';

    public string $hasta = '';

    public string $agrupacion = 'dia';

    public function mount(): void
    {
        $this->preset30();
    }

    public function boot(): void
    {
        Gate::authorize('libro-diario.reportes.viewAny');
    }

    public function updatedAgrupacion(string $valor): void
    {
        if (! in_array($valor, ['dia', 'semana', 'mes'], true)) {
            $this->agrupacion = 'dia';
        }
    }

    public function preset7(): void
    {
        $hoy = CarbonImmutable::now()->startOfDay();
        $this->hasta = $hoy->toDateString();
        $this->desde = $hoy->subDays(6)->toDateString();
        $this->agrupacion = 'dia';
    }

    public function preset30(): void
    {
        $hoy = CarbonImmutable::now()->startOfDay();
        $this->hasta = $hoy->toDateString();
        $this->desde = $hoy->subDays(29)->toDateString();
        $this->agrupacion = 'dia';
    }

    public function presetMesActual(): void
    {
        $hoy = CarbonImmutable::now()->startOfDay();
        $this->desde = $hoy->startOfMonth()->toDateString();
        $this->hasta = $hoy->endOfMonth()->toDateString();
        $this->agrupacion = 'dia';
    }

    public function presetMesAnterior(): void
    {
        $hoy = CarbonImmutable::now()->startOfMonth()->subMonthNoOverflow();
        $this->desde = $hoy->startOfMonth()->toDateString();
        $this->hasta = $hoy->endOfMonth()->toDateString();
        $this->agrupacion = 'dia';
    }

    public function render(): View
    {
        $hoy = CarbonImmutable::now()->startOfDay();
        $desde = $this->parseFecha($this->desde) ?? $hoy->subDays(29);
        $hasta = $this->parseFecha($this->hasta) ?? $hoy;

        if ($desde->greaterThan($hasta)) {
            [$desde, $hasta] = [$hasta, $desde];
            $this->desde = $desde->toDateString();
            $this->hasta = $hasta->toDateString();
        }

        if ((int) round($desde->diffInDays($hasta, true)) > 366) {
            $desde = $hasta->subDays(366);
            $this->desde = $desde->toDateString();
        }

        $agrupacion = in_array($this->agrupacion, ['dia', 'semana', 'mes'], true)
            ? $this->agrupacion
            : 'dia';

        $reporte = app(ReporteLibroDiarioService::class)->reporteCompleto(
            (int) auth()->user()->getOwnerId(),
            $desde,
            $hasta,
            $agrupacion,
            $hoy,
        );

        return view('livewire.libro-diario.graficos.index', [
            'reporte' => $reporte,
        ])->layout('components.app-layout', [
            'title' => 'Gráficos y Reportes · Libro Diario',
            'breadcrumbs' => [
                ['title' => 'Libro Diario', 'href' => route('libro-diario.graficos.index')],
                ['title' => 'Gráficos y Reportes', 'href' => route('libro-diario.graficos.index')],
            ],
        ]);
    }

    private function parseFecha(string $valor): ?CarbonImmutable
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);

        if (! $fecha || $fecha->format('Y-m-d') !== $valor) {
            return null;
        }

        return CarbonImmutable::instance($fecha)->startOfDay();
    }
}
