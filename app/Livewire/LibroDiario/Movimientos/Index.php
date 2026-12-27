<?php

namespace App\Livewire\LibroDiario\Movimientos;

use App\Actions\LibroDiario\ActualizarMovimientoFinanciero;
use App\Actions\LibroDiario\CrearMovimientoFinanciero;
use App\Actions\LibroDiario\EliminarMovimientoFinanciero;
use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\MovimientoFinanciero;
use App\Services\LibroDiario\ResumenMovimientosService;
use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Movimientos · Libro Diario')]
class Index extends Component
{
    use WithPagination;

    public string $desde = '';

    public string $hasta = '';

    public string $tipo = '';

    public string $estado = '';

    public string $categoria = '';

    public string $busqueda = '';

    public bool $formulario = false;

    #[Locked]
    public ?int $editando = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $mensaje = '';

    public function boot(): void
    {
        Gate::authorize('libro-diario.movimientos.viewAny');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['desde', 'hasta', 'tipo', 'estado', 'categoria', 'busqueda'], true)) {
            $this->resetPage();
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset('desde', 'hasta', 'tipo', 'estado', 'categoria', 'busqueda');
        $this->resetPage();
    }

    public function nuevo(): void
    {
        Gate::authorize('libro-diario.movimientos.create');
        $this->resetValidation();
        $this->editando = null;
        $this->mensaje = '';
        $this->form = [
            'tipo' => TipoMovimiento::Ingreso->value,
            'monto' => '',
            'fecha' => now()->toDateString(),
            'categoria' => '',
            'metodo_pago' => '',
            'referencia' => '',
            'nota' => '',
            'estado' => EstadoMovimiento::Confirmado->value,
        ];
        $this->formulario = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('libro-diario.movimientos.edit');

        $movimiento = $this->movimientosDelOwner()->findOrFail($id);
        $this->resetValidation();
        $this->mensaje = '';
        $this->editando = $movimiento->id;
        $this->form = [
            'tipo' => $movimiento->tipo->value,
            'monto' => $movimiento->monto,
            'fecha' => $movimiento->fecha->toDateString(),
            'categoria' => $movimiento->categoria,
            'metodo_pago' => $movimiento->metodo_pago ?? '',
            'referencia' => $movimiento->referencia ?? '',
            'nota' => $movimiento->nota ?? '',
            'estado' => $movimiento->estado->value,
        ];
        $this->formulario = true;
    }

    public function cerrar(): void
    {
        $this->resetValidation();
        $this->reset('formulario', 'editando', 'form');
    }

    public function guardar(CrearMovimientoFinanciero $crear, ActualizarMovimientoFinanciero $actualizar): void
    {
        $esEdicion = $this->editando !== null;

        if ($esEdicion) {
            Gate::authorize('libro-diario.movimientos.edit');
        } else {
            Gate::authorize('libro-diario.movimientos.create');
        }

        $reglas = [];

        foreach (ReglasLibroDiario::movimiento() as $campo => $regla) {
            $reglas['form.'.$campo] = $regla;
        }

        $validated = $this->validate($reglas)['form'];

        if ($esEdicion) {
            $movimiento = $this->movimientosDelOwner()->findOrFail($this->editando);
            $actualizar->ejecutar(auth()->user(), $movimiento, $validated);
            $this->mensaje = 'Movimiento actualizado correctamente.';
        } else {
            $crear->ejecutar(auth()->user(), $validated);
            $this->mensaje = 'Movimiento registrado correctamente.';
        }

        $this->resetValidation();
        $this->reset('formulario', 'editando', 'form');
        $this->resetPage();
    }

    public function eliminar(int $id, EliminarMovimientoFinanciero $eliminar): void
    {
        Gate::authorize('libro-diario.movimientos.delete');

        $movimiento = $this->movimientosDelOwner()->findOrFail($id);
        $eliminar->ejecutar(auth()->user(), $movimiento);

        $this->mensaje = 'Movimiento eliminado correctamente.';
        $this->resetPage();
    }

    /**
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        return array_filter([
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'tipo' => $this->tipo,
            'estado' => $this->estado,
            'categoria' => $this->categoria,
            'search' => $this->busqueda,
        ], static fn (string $valor): bool => trim($valor) !== '');
    }

    public function render(): View
    {
        $resumenes = app(ResumenMovimientosService::class);
        $ownerId = (int) auth()->user()->getOwnerId();
        $filtros = $this->filtros();

        $movimientos = $resumenes
            ->query($ownerId, $filtros)
            ->with('aporte')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.libro-diario.movimientos.index', [
            'movimientos' => $movimientos,
            'resumen' => $resumenes->resumen($ownerId, $filtros),
            'categorias' => $resumenes->categorias($ownerId),
            'tipos' => $resumenes->tipos(),
            'estados' => array_map(
                static fn (EstadoMovimiento $estado): array => [
                    'value' => $estado->value,
                    'label' => $estado->label(),
                ],
                EstadoMovimiento::cases(),
            ),
            'filtrosExportacion' => $filtros,
        ])->layout('components.app-layout', [
            'title' => 'Movimientos · Libro Diario',
            'breadcrumbs' => [
                ['title' => 'Libro Diario', 'href' => route('libro-diario.movimientos.index')],
                ['title' => 'Movimientos', 'href' => route('libro-diario.movimientos.index')],
            ],
        ]);
    }

    /**
     * @return Builder<MovimientoFinanciero>
     */
    private function movimientosDelOwner(): Builder
    {
        return MovimientoFinanciero::query()
            ->where('owner_id', (int) auth()->user()->getOwnerId());
    }
}
