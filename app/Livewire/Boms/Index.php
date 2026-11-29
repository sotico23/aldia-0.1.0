<?php

namespace App\Livewire\Boms;

use App\Helpers\SearchHelper;
use App\Http\Controllers\Backend\BomController;
use App\Models\Bom;
use App\Models\Producto;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Composiciones')]
class Index extends Component
{
    use WithPagination;

    public const TIPOS = [
        'bom' => ['Listas de Materiales (BOM)', 'Producto Final', 'Material'],
        'recipe' => ['Recetas', 'Plato / Producto', 'Ingrediente'],
        'kit' => ['Kits y Paquetes', 'Kit / Paquete', 'Componente'],
        'formula' => ['Fórmulas', 'Producto Base', 'Insumo'],
        'custom' => ['Composiciones', 'Producto', 'Componente'],
    ];

    public const UNIDADES = ['unid', 'kg', 'gr', 'litro', 'ml', 'm', 'm²', 'paq', 'caja', 'docena', 'porción', 'pieza'];

    private const COLORES = ['#8b5cf6', '#10b981', '#f59e0b', '#3b82f6', '#ef4444', '#14b8a6', '#ec4899', '#6366f1'];

    public string $busqueda = '';

    public string $activo = '';

    public string $tipo = '';

    public string $orden = 'nombre';

    public string $direccion = 'asc';

    public string $vista = 'tabla';

    public bool $formOpen = false;

    public bool $canvasOpen = false;

    public string $mensaje = '';

    public float $margen = 30;

    #[Locked]
    public ?int $editando = null;

    #[Locked]
    public ?int $detalle = null;

    public array $form = [];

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
        $this->form = $this->formPorDefecto();
        $this->formOpen = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('mrp.boms.edit');
        $bom = $this->boms()->findOrFail($id);
        $this->cerrar();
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
            'cantidad' => 1,
            'unidad' => 'unid',
            'costo_unitario' => 0,
            'costo_total' => 0,
            'x' => 40 + (count($this->form['materiales'] ?? []) % 4) * 190,
            'y' => 40 + intdiv(count($this->form['materiales'] ?? []), 4) * 96,
        ];
    }

    public function quitarMaterial(int $index): void
    {
        unset($this->form['materiales'][$index]);
        $this->form['materiales'] = array_values($this->form['materiales']);
    }

    /** Recalcula el costo total de una fila al cambiar cantidad o costo unitario. */
    public function actualizarMaterial(int $index): void
    {
        if (! isset($this->form['materiales'][$index])) {
            return;
        }

        $material = &$this->form['materiales'][$index];
        $material['costo_total'] = round(
            (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0),
            2,
        );
    }

    public function abrirCanvas(): void
    {
        if (! $this->formOpen) {
            $this->nueva();
        }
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

    /** Agrega un producto del catálogo como material arrastrado al lienzo. */
    public function agregarMaterialProducto(int $productoId): void
    {
        Gate::authorize('mrp.boms.create');
        $producto = Producto::where('owner_id', auth()->user()->getOwnerId())->findOrFail($productoId);
        $unidad = match ($producto->unidad_medida) {
            'kg' => 'kg',
            'lt' => 'litro',
            default => 'unid',
        };
        $total = count($this->form['materiales'] ?? []);

        $this->form['materiales'][] = [
            'producto_id' => $producto->id,
            'nombre' => $producto->nombre,
            'cantidad' => 1,
            'unidad' => $unidad,
            'costo_unitario' => $this->costoPorUnidad($producto, $unidad),
            'costo_total' => $this->costoPorUnidad($producto, $unidad),
            'x' => 40 + ($total % 4) * 190,
            'y' => 40 + intdiv($total, 4) * 96,
        ];
        $this->resetValidation();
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

        $material = &$this->form['materiales'][$index];
        $material['unidad'] = $unidad;
        if (! empty($material['producto_id'])) {
            $producto = Producto::where('owner_id', auth()->user()->getOwnerId())
                ->find($material['producto_id']);
            if ($producto !== null) {
                $material['costo_unitario'] = $this->costoPorUnidad($producto, $unidad);
            }
        }
        $material['costo_total'] = round(
            (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0),
            2,
        );
    }

    public function colorMaterial(int $index): string
    {
        return self::COLORES[$index % count(self::COLORES)];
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
            $costoUnitario = (float) ($material['costo_unitario'] ?? 0);
            $materiales[] = [
                'producto_id' => $material['producto_id'] ?? null,
                'nombre' => trim((string) $material['nombre']),
                'cantidad' => $cantidad,
                'unidad' => $material['unidad'] ?: 'unid',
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
                $this->addError('form.'.$campo, $mensajes);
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

    public function costoMateriales(Bom $bom): float
    {
        return collect($bom->materiales ?? [])
            ->sum(fn (array $material): float =>
                (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0));
    }

    public function precioSugerido(Bom $bom): float
    {
        return $this->costoMateriales($bom) * (1 + $this->margen / 100);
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
            'materialesDisponibles' => Producto::where('owner_id', auth()->user()->getOwnerId())
                ->where('activo', true)
                ->whereNull('parent_id')
                ->orderBy('nombre')
                ->limit(200)
                ->get(['id', 'nombre', 'codigo', 'precio_compra', 'precio_venta', 'unidad_medida']),
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Composiciones', 'href' => route('boms.index')]],
        ]);
    }

    private function boms(): Builder
    {
        return Bom::where('owner_id', auth()->user()->getOwnerId());
    }

    /** @return array<int, array<string, mixed>> */
    private function materialesComoArray(Bom $bom): array
    {
        return collect($bom->materiales ?? [])
            ->map(fn ($material): array => [
                'producto_id' => $material['producto_id'] ?? null,
                'nombre' => (string) ($material['nombre'] ?? ''),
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

    /** Costo de una unidad de medida a partir del precio base del producto. */
    private function costoPorUnidad(Producto $producto, string $unidad): float
    {
        $precio = (float) ($producto->precio_compra ?: $producto->precio_venta);
        $base = $producto->unidad_medida ?: 'unidad';

        return match (true) {
            $base === 'kg' && $unidad === 'gr' => round($precio / 1000, 2),
            $base === 'lt' && $unidad === 'ml' => round($precio / 1000, 2),
            $base === 'unidad' && $unidad === 'docena' => round($precio * 12, 2),
            $base === 'unidad' && $unidad === 'caja' => round($precio * 12, 2),
            default => $precio,
        };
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
