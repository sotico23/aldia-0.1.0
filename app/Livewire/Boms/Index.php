<?php

namespace App\Livewire\Boms;

use App\Helpers\SearchHelper;
use App\Http\Controllers\Backend\BomController;
use App\Imports\BomsImport;
use App\Models\Bom;
use App\Traits\RecuerdaVistaListado;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

#[Title('Composiciones')]
class Index extends Component
{
    use RecuerdaVistaListado, WithFileUploads, WithPagination;

    private const CLAVE_LISTADO = 'boms';

    public const TIPOS = [
        'bom' => ['Listas de Materiales (BOM)', 'Producto Final', 'Material'],
        'recipe' => ['Recetas', 'Plato / Producto', 'Ingrediente'],
        'kit' => ['Kits y Paquetes', 'Kit / Paquete', 'Componente'],
        'formula' => ['Fórmulas', 'Producto Base', 'Insumo'],
        'custom' => ['Composiciones', 'Producto', 'Componente'],
    ];

    public const UNIDADES = ['unid', 'kg', 'gr', 'litro', 'ml', 'm', 'm²', 'paq', 'caja', 'docena', 'porción', 'pieza'];

    private const COLORES = ['#8b5cf6', '#10b981', '#f59e0b', '#3b82f6', '#ef4444', '#14b8a6', '#ec4899', '#6366f1'];

    /** Unidades canónicas por familia (gramo, ml, cm y unidad suelta). */
    private const FACTORES = [
        'gr' => ['familia' => 'peso', 'factor' => 1],
        'kg' => ['familia' => 'peso', 'factor' => 1000],
        'ml' => ['familia' => 'volumen', 'factor' => 1],
        'litro' => ['familia' => 'volumen', 'factor' => 1000],
        'cm' => ['familia' => 'longitud', 'factor' => 1],
        'm' => ['familia' => 'longitud', 'factor' => 100],
        'm²' => ['familia' => 'area', 'factor' => 1],
        'unid' => ['familia' => 'unidad', 'factor' => 1],
        'pieza' => ['familia' => 'unidad', 'factor' => 1],
        'porción' => ['familia' => 'unidad', 'factor' => 1],
        'paq' => ['familia' => 'unidad', 'factor' => 1],
        'docena' => ['familia' => 'unidad', 'factor' => 12],
        'caja' => ['familia' => 'unidad', 'factor' => 12],
    ];

    public function factores(): array
    {
        return self::FACTORES;
    }

    public string $busqueda = '';

    public string $activo = '';

    public string $tipo = '';

    public string $orden = 'nombre';

    public string $direccion = 'asc';

    public bool $formOpen = false;

    public bool $canvasOpen = false;

    public string $mensaje = '';

    /** Sin tipar para que un campo vacío no elimine la propiedad (Livewire la desasigna). */
    public $margen = 30;

    public $precioFinal = 0;

    #[Locked]
    public ?int $editando = null;

    #[Locked]
    public ?int $detalle = null;

    public array $form = [];

    public $archivo = null;

    public function boot(): void
    {
        Gate::authorize('mrp.boms.viewAny');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['busqueda', 'activo', 'tipo'], true)) {
            $this->resetPage();
        }
    }

    public function setTipo(string $tipo): void
    {
        $this->tipo = $this->tipo === $tipo ? '' : $tipo;
        $this->resetPage();
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'activo', 'tipo');
        $this->resetPage();
    }

    public function ordenar(string $campo): void
    {
        if (! in_array($campo, ['nombre', 'tipo', 'producto_final', 'cantidad'], true)) {
            return;
        }

        $this->direccion = $this->orden === $campo && $this->direccion === 'asc' ? 'desc' : 'asc';
        $this->orden = $campo;
        $this->resetPage();
    }

    public function nueva(): void
    {
        Gate::authorize('mrp.boms.create');
        $this->cerrar();
        $this->precioFinal = 0;
        $this->form = $this->formPorDefecto();
        $this->formOpen = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('mrp.boms.edit');
        $bom = $this->boms()->findOrFail($id);
        $this->cerrar();
        $this->precioFinal = 0;
        $this->editando = $bom->id;
        $this->form = [
            'nombre' => $bom->nombre,
            'tipo' => $bom->tipo ?: 'bom',
            'producto_final' => $bom->producto_final ?? '',
            'cantidad' => $bom->cantidad ?? 1,
            'activo' => (bool) $bom->activo,
            'notas' => $bom->notas ?? '',
            'materiales' => $this->materialesComoArray($bom),
        ];
        $this->formOpen = true;
    }

    public function ver(int $id): void
    {
        $this->detalle = $this->boms()->findOrFail($id)->id;
    }

    public function cerrarDetalle(): void
    {
        $this->reset('detalle');
    }

    public function cerrar(): void
    {
        $this->reset('formOpen', 'form', 'editando', 'detalle');
        $this->resetValidation();
    }

    public function agregarMaterial(): void
    {
        $this->form['materiales'][] = [
            'producto_id' => null,
            'nombre' => '',
            'base_cantidad' => 1,
            'base_unidad' => 'kg',
            'base_costo' => 0,
            'cantidad' => 1,
            'unidad' => 'kg',
            'costo_unitario' => 0,
            'costo_total' => 0,
            'x' => 16 + (count($this->form['materiales'] ?? []) % 2) * 312,
            'y' => 16 + intdiv(count($this->form['materiales'] ?? []), 2) * 280,
        ];
    }

    public function quitarMaterial(int $index): void
    {
        unset($this->form['materiales'][$index]);
        $this->form['materiales'] = array_values($this->form['materiales']);
    }

    /** Recalcula el costo unitario y el costo total según presentación base y cantidad usada. */
    public function actualizarMaterial(int $index): void
    {
        if (! isset($this->form['materiales'][$index])) {
            return;
        }

        $material = &$this->form['materiales'][$index];
        $material['costo_unitario'] = $this->calcularCostoUnitario($material);
        $material['costo_total'] = round(
            (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0),
            2,
        );
    }

    public function cambiarBase(int $index): void
    {
        $this->actualizarMaterial($index);
    }

    public function abrirCanvas(): void
    {
        if (! $this->formOpen) {
            $this->nueva();
        }
        $this->formOpen = false;
        $this->canvasOpen = true;
    }

    public function cerrarCanvas(): void
    {
        $this->canvasOpen = false;
    }

    public function guardarDesdeCanvas(BomController $controller): void
    {
        $this->guardar($controller);
        if (! $this->getErrorBag()->isEmpty()) {
            return;
        }
        $this->canvasOpen = false;
    }

    public function moverMaterial(int $index, int $x, int $y): void
    {
        if (! isset($this->form['materiales'][$index])) {
            return;
        }
        $this->form['materiales'][$index]['x'] = max(0, $x);
        $this->form['materiales'][$index]['y'] = max(0, $y);
    }

    /** Recalcula el costo unitario al elegir otra medida (gramos, cm, docena...). */
    public function cambiarUnidad(int $index, string $unidad): void
    {
        if (! isset($this->form['materiales'][$index])) {
            return;
        }
        if (! in_array($unidad, self::UNIDADES, true)) {
            return;
        }

        $this->form['materiales'][$index]['unidad'] = $unidad;
        $this->actualizarMaterial($index);
    }

    public function colorMaterial(int $index): string
    {
        return self::COLORES[$index % count(self::COLORES)];
    }

    /** Costo del material calculado en el momento, aunque no se haya guardado. */
    public function costoMaterial(int $index): float
    {
        $material = $this->form['materiales'][$index] ?? [];

        return round(
            (float) ($material['cantidad'] ?? 0) * $this->calcularCostoUnitario($material),
            2,
        );
    }

    public function costoTotalMateriales(): float
    {
        $total = 0.0;
        foreach ($this->form['materiales'] ?? [] as $index => $material) {
            $total += $this->costoMaterial($index);
        }

        return round($total, 2);
    }

    /** Porcentaje del precio final que se gasta en materiales. */
    public function porcentajeCosto(): float
    {
        $precio = (float) $this->precioFinal;
        if ($precio <= 0) {
            return 0.0;
        }

        return round($this->costoTotalMateriales() / $precio * 100, 1);
    }

    public function porcentajeGanancia(): float
    {
        $precio = (float) $this->precioFinal;
        if ($precio <= 0) {
            return 0.0;
        }

        return round(($precio - $this->costoTotalMateriales()) / $precio * 100, 1);
    }

    public function gananciaFinal(): float
    {
        return round((float) $this->precioFinal - $this->costoTotalMateriales(), 2);
    }

    public function guardar(BomController $controller): void
    {
        Gate::authorize($this->editando === null ? 'mrp.boms.create' : 'mrp.boms.edit');

        $datos = $this->form;
        $datos['activo'] = ! empty($datos['activo']) ? '1' : '0';
        $datos['producto_final'] = ($datos['producto_final'] ?? '') === '' ? null : $datos['producto_final'];
        $datos['notas'] = ($datos['notas'] ?? '') === '' ? null : $datos['notas'];

        $materiales = [];
        foreach ($datos['materiales'] ?? [] as $material) {
            if (trim((string) ($material['nombre'] ?? '')) === '') {
                continue;
            }
            $cantidad = (float) ($material['cantidad'] ?? 0);
            $costoUnitario = $this->calcularCostoUnitario($material);
            $materiales[] = [
                'producto_id' => ($material['producto_id'] ?? null) ?: null,
                'nombre' => trim((string) $material['nombre']),
                'base_cantidad' => (float) ($material['base_cantidad'] ?? 1),
                'base_unidad' => ($material['base_unidad'] ?? '') ?: 'unid',
                'base_costo' => (float) ($material['base_costo'] ?? 0),
                'cantidad' => $cantidad,
                'unidad' => ($material['unidad'] ?? '') ?: 'unid',
                'costo_unitario' => $costoUnitario,
                'costo_total' => round($cantidad * $costoUnitario, 2),
                'x' => (int) ($material['x'] ?? 40),
                'y' => (int) ($material['y'] ?? 40),
            ];
        }
        $datos['materiales'] = $materiales;

        $request = Request::create('/boms', 'POST', $datos);
        try {
            if ($this->editando === null) {
                $controller->crearBom($request);
                $this->mensaje = 'Composición creada correctamente.';
            } else {
                $controller->actualizarBom($request, $this->boms()->findOrFail($this->editando));
                $this->mensaje = 'Composición actualizada correctamente.';
            }
        } catch (ValidationException $error) {
            foreach ($error->errors() as $campo => $mensajes) {
                $mensaje = is_array($mensajes) ? (string) ($mensajes[0] ?? '') : (string) $mensajes;
                $this->addError('form.'.$campo, $mensaje);
            }

            return;
        }

        $this->cerrar();
        $this->resetPage();
    }

    public function eliminar(int $id, BomController $controller): void
    {
        Gate::authorize('mrp.boms.delete');
        $controller->eliminarBom($this->boms()->findOrFail($id));
        $this->mensaje = 'Composición eliminada correctamente.';
        $this->resetPage();
    }

    public function importar(): void
    {
        Gate::authorize('mrp.boms.import');
        $this->validate([
            'archivo' => 'required|file|mimes:csv,txt,xlsx,xls|max:12288',
        ]);

        $this->mensaje = '';

        try {
            Excel::import(new BomsImport, $this->archivo);
            $this->mensaje = 'Composiciones importadas correctamente.';
        } catch (\Throwable $exception) {
            report($exception);
            $this->addError('archivo', 'No se pudo importar el archivo. Verifica el formato e inténtalo nuevamente.');
        }

        $this->reset('archivo');
        $this->resetPage();
    }

    public function costoMateriales(Bom $bom): float
    {
        return collect($bom->materiales ?? [])
            ->sum(fn (array $material): float => (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0));
    }

    public function precioSugerido(Bom $bom): float
    {
        return $this->costoMateriales($bom) * (1 + (float) $this->margen / 100);
    }

    public function render(): View
    {
        $termino = mb_substr(trim($this->busqueda), 0, 120);
        $like = '%'.SearchHelper::escapeLike($termino).'%';

        $orden = in_array($this->orden, ['nombre', 'tipo', 'producto_final', 'cantidad'], true)
            ? $this->orden
            : 'nombre';
        $direccion = $this->direccion === 'desc' ? 'desc' : 'asc';

        $boms = $this->boms()
            ->when($termino !== '', function (Builder $query) use ($like): void {
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('nombre', 'like', $like)
                        ->orWhere('producto_final', 'like', $like);
                });
            })
            ->when($this->activo !== '', fn (Builder $query): Builder => $query->where('activo', $this->activo === '1'))
            ->when($this->tipo !== '', fn (Builder $query): Builder => $query->where('tipo', $this->tipo))
            ->orderBy($orden, $direccion)
            ->orderBy('id')
            ->paginate(15);

        return view('livewire.boms.index', [
            'boms' => $boms,
            'bomDetalle' => $this->detalle === null ? null : $this->boms()->find($this->detalle),
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Composiciones', 'href' => route('boms.index')]],
        ]);
    }

    private function boms(): Builder
    {
        return Bom::where('owner_id', auth()->user()->getOwnerId());
    }

    /** Costo de una unidad usada a partir de la presentación base (ej.: 1 kg = 1000 → 100 g = 100). */
    private function calcularCostoUnitario(array $material): float
    {
        $baseCantidad = (float) ($material['base_cantidad'] ?? 0);
        $baseCosto = (float) ($material['base_costo'] ?? 0);
        $baseUnidad = (string) ($material['base_unidad'] ?? 'unid');
        $unidad = (string) ($material['unidad'] ?? $baseUnidad);

        if ($baseCosto <= 0 || $baseCantidad <= 0) {
            return (float) ($material['costo_unitario'] ?? 0);
        }

        $base = self::FACTORES[$baseUnidad] ?? ['familia' => 'unidad', 'factor' => 1];
        $usada = self::FACTORES[$unidad] ?? ['familia' => 'unidad', 'factor' => 1];

        if ($base['familia'] !== $usada['familia']) {
            return (float) ($material['costo_unitario'] ?? 0);
        }

        $cantidadBase = $baseCantidad * $base['factor'];
        if ($cantidadBase <= 0) {
            return 0.0;
        }

        return round(($baseCosto / $cantidadBase) * $usada['factor'], 4);
    }

    /** @return array<int, array<string, mixed>> */
    private function materialesComoArray(Bom $bom): array
    {
        return collect($bom->materiales ?? [])
            ->map(fn ($material): array => [
                'producto_id' => $material['producto_id'] ?? null,
                'nombre' => (string) ($material['nombre'] ?? ''),
                'base_cantidad' => (float) ($material['base_cantidad'] ?? 1),
                'base_unidad' => (string) ($material['base_unidad'] ?? 'unid'),
                'base_costo' => (float) ($material['base_costo'] ?? 0),
                'cantidad' => (float) ($material['cantidad'] ?? 0),
                'unidad' => (string) ($material['unidad'] ?? 'unid'),
                'costo_unitario' => (float) ($material['costo_unitario'] ?? 0),
                'costo_total' => (float) ($material['costo_total'] ?? 0),
                'x' => (int) ($material['x'] ?? 40),
                'y' => (int) ($material['y'] ?? 40),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function formPorDefecto(): array
    {
        return [
            'nombre' => '',
            'tipo' => 'bom',
            'producto_final' => '',
            'cantidad' => 1,
            'activo' => true,
            'notas' => '',
            'materiales' => [],
        ];
    }
}
