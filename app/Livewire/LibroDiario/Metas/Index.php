<?php

namespace App\Livewire\LibroDiario\Metas;

use App\Actions\LibroDiario\ActualizarMetaFinanciera;
use App\Actions\LibroDiario\CrearMetaFinanciera;
use App\Actions\LibroDiario\EliminarAporteMeta;
use App\Actions\LibroDiario\EliminarMetaFinanciera;
use App\Actions\LibroDiario\RegistrarAporteMeta;
use App\Enums\LibroDiario\EstadoMeta;
use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Services\LibroDiario\CalcularProgresoMeta;
use App\Support\LibroDiario\ReglasLibroDiario;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Metas Financieras · Libro Diario')]
class Index extends Component
{
    use WithPagination;

    public string $busqueda = '';

    public string $estadoFiltro = '';

    public string $prioridad = '';

    public bool $formulario = false;

    #[Locked]
    public ?int $editando = null;

    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?int $aportesMetaId = null;

    public string $aporteMovimientoId = '';

    public string $aporteMonto = '';

    public string $aporteFecha = '';

    public string $aporteNota = '';

    public string $mensaje = '';

    public function boot(): void
    {
        Gate::authorize('libro-diario.metas.viewAny');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['busqueda', 'estadoFiltro', 'prioridad'], true)) {
            $this->resetPage();
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'estadoFiltro', 'prioridad');
        $this->resetPage();
    }

    public function nuevo(): void
    {
        Gate::authorize('libro-diario.metas.create');
        $this->resetValidation();
        $this->editando = null;
        $this->mensaje = '';
        $this->form = [
            'nombre' => '',
            'monto_objetivo' => '',
            'fecha_limite' => now()->addMonth()->toDateString(),
            'prioridad' => PrioridadMeta::Media->value,
            'categoria' => '',
        ];
        $this->formulario = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('libro-diario.metas.edit');

        $meta = $this->metasDelOwner()->findOrFail($id);
        $this->resetValidation();
        $this->mensaje = '';
        $this->editando = $meta->id;
        $this->form = [
            'nombre' => $meta->nombre,
            'monto_objetivo' => $meta->monto_objetivo,
            'fecha_limite' => $meta->fecha_limite->toDateString(),
            'prioridad' => $meta->prioridad->value,
            'categoria' => $meta->categoria ?? '',
        ];
        $this->formulario = true;
    }

    public function cerrar(): void
    {
        $this->resetValidation();
        $this->reset('formulario', 'editando', 'form');
    }

    public function guardar(CrearMetaFinanciera $crear, ActualizarMetaFinanciera $actualizar): void
    {
        $esEdicion = $this->editando !== null;

        if ($esEdicion) {
            Gate::authorize('libro-diario.metas.edit');
        } else {
            Gate::authorize('libro-diario.metas.create');
        }

        $reglas = [];

        foreach (ReglasLibroDiario::meta() as $campo => $regla) {
            $reglas['form.'.$campo] = $regla;
        }

        $validated = $this->validate($reglas)['form'];

        if ($esEdicion) {
            $meta = $this->metasDelOwner()->findOrFail($this->editando);
            $actualizar->ejecutar(auth()->user(), $meta, $validated);
            $this->mensaje = 'Meta financiera actualizada correctamente.';
        } else {
            $crear->ejecutar(auth()->user(), $validated);
            $this->mensaje = 'Meta financiera creada correctamente.';
        }

        $this->resetValidation();
        $this->reset('formulario', 'editando', 'form');
        $this->resetPage();
    }

    public function eliminarMeta(int $id, EliminarMetaFinanciera $eliminar): void
    {
        Gate::authorize('libro-diario.metas.delete');

        $meta = $this->metasDelOwner()->findOrFail($id);
        $eliminar->ejecutar(auth()->user(), $meta);

        if ($this->aportesMetaId === $meta->id) {
            $this->cerrarAportes();
        }

        $this->mensaje = 'Meta financiera eliminada correctamente.';
        $this->resetPage();
    }

    public function abrirAportes(int $id): void
    {
        Gate::authorize('libro-diario.metas.view');

        $meta = $this->metasDelOwner()->findOrFail($id);
        $this->resetValidation();
        $this->aportesMetaId = $meta->id;
        $this->aporteMovimientoId = '';
        $this->aporteMonto = '';
        $this->aporteFecha = now()->toDateString();
        $this->aporteNota = '';
    }

    public function cerrarAportes(): void
    {
        $this->resetValidation();
        $this->reset('aportesMetaId', 'aporteMovimientoId', 'aporteMonto', 'aporteFecha', 'aporteNota');
    }

    public function guardarAporte(RegistrarAporteMeta $registrar): void
    {
        Gate::authorize('libro-diario.aportes.create');

        if ($this->aportesMetaId === null) {
            return;
        }

        $validated = $this->validate([
            'aporteMovimientoId' => ['nullable', 'integer', 'min:1'],
            'aporteMonto' => ['nullable', 'required_without:aporteMovimientoId', 'integer', 'min:1', 'max:'.ReglasLibroDiario::MONTO_MAX],
            'aporteFecha' => ['nullable', 'required_without:aporteMovimientoId', 'date_format:Y-m-d'],
            'aporteNota' => ['nullable', 'string', 'max:500'],
        ]);

        $meta = $this->metasDelOwner()->findOrFail($this->aportesMetaId);

        $movimientoId = trim((string) ($validated['aporteMovimientoId'] ?? ''));
        $monto = trim((string) ($validated['aporteMonto'] ?? ''));
        $fecha = trim((string) ($validated['aporteFecha'] ?? ''));

        try {
            $registrar->ejecutar(auth()->user(), $meta, [
                'movimiento_id' => $movimientoId !== '' ? $movimientoId : null,
                'monto' => $monto !== '' ? $monto : null,
                'fecha' => $fecha !== '' ? $fecha : null,
                'nota' => $validated['aporteNota'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            $mapa = [
                'movimiento_id' => 'aporteMovimientoId',
                'monto' => 'aporteMonto',
                'fecha' => 'aporteFecha',
                'nota' => 'aporteNota',
            ];

            foreach ($exception->errors() as $campo => $mensajes) {
                $this->addError($mapa[$campo] ?? $campo, $mensajes[0]);
            }

            return;
        }

        $this->cerrarAportes();
        $this->mensaje = 'Aporte registrado correctamente.';
        $this->resetPage();
    }

    public function eliminarAporte(int $aporteId, EliminarAporteMeta $eliminar): void
    {
        Gate::authorize('libro-diario.aportes.delete');

        $aporte = AporteMeta::query()
            ->where('owner_id', (int) auth()->user()->getOwnerId())
            ->whereKey($aporteId)
            ->firstOrFail();

        $eliminar->ejecutar(auth()->user(), $aporte);
        $this->mensaje = 'Aporte eliminado correctamente.';
    }

    public function render(): View
    {
        $ownerId = (int) auth()->user()->getOwnerId();
        $progreso = app(CalcularProgresoMeta::class);

        $metas = $progreso->listar(
            $ownerId,
            [
                'search' => $this->busqueda,
                'estado' => $this->estadoFiltro,
                'prioridad' => $this->prioridad,
            ],
            12,
            (int) $this->getPage(),
        );

        $todasLasMetas = MetaFinanciera::query()
            ->where('owner_id', $ownerId)
            ->with('aportes')
            ->get();

        $metaSeleccionada = null;
        $aportes = collect();
        $ingresosDisponibles = collect();

        if ($this->aportesMetaId !== null) {
            $metaSeleccionada = $todasLasMetas->firstWhere('id', $this->aportesMetaId);

            if ($metaSeleccionada) {
                $aportes = AporteMeta::query()
                    ->where('owner_id', $ownerId)
                    ->where('meta_id', $metaSeleccionada->id)
                    ->with('movimiento')
                    ->orderByDesc('fecha')
                    ->orderByDesc('id')
                    ->get();

                $ingresosDisponibles = MovimientoFinanciero::query()
                    ->where('owner_id', $ownerId)
                    ->where('tipo', TipoMovimiento::Ingreso->value)
                    ->where('estado', EstadoMovimiento::Confirmado->value)
                    ->whereDoesntHave('aporte')
                    ->orderByDesc('fecha')
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get(['id', 'monto', 'fecha', 'categoria', 'referencia', 'nota']);
            }
        }

        return view('livewire.libro-diario.metas.index', [
            'metas' => $metas,
            'resumen' => $progreso->resumenGlobal($todasLasMetas),
            'metaSeleccionada' => $metaSeleccionada,
            'progresoSeleccionado' => $metaSeleccionada ? $progreso->calcular($metaSeleccionada) : null,
            'aportes' => $aportes,
            'ingresosDisponibles' => $ingresosDisponibles,
            'prioridades' => PrioridadMeta::cases(),
            'estados' => EstadoMeta::cases(),
        ])->layout('components.app-layout', [
            'title' => 'Metas Financieras · Libro Diario',
            'breadcrumbs' => [
                ['title' => 'Libro Diario', 'href' => route('libro-diario.metas.index')],
                ['title' => 'Metas Financieras', 'href' => route('libro-diario.metas.index')],
            ],
        ]);
    }

    /**
     * @return Builder<MetaFinanciera>
     */
    private function metasDelOwner(): Builder
    {
        return MetaFinanciera::query()
            ->where('owner_id', (int) auth()->user()->getOwnerId());
    }
}
