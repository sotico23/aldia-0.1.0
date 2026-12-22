<?php

namespace App\Livewire\Productos;

use App\Enums\Currency;
use App\Helpers\SearchHelper;
use App\Http\Controllers\Backend\ProductoController;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\SkuVariante;
use App\Models\Variante;
use App\Services\OpenFoodFactsService;
use App\Services\SkuCatalogService;
use App\Support\SkuNormalizer;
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

#[Title('Productos')]
class Index extends Component
{
    use RecuerdaVistaListado, WithFileUploads, WithPagination;

    private const CLAVE_LISTADO = 'productos';

    private const IMAGE_KEYS = ['imagen', 'imagen2', 'imagen3', 'imagen4', 'imagen5'];

    public string $busqueda = '';

    public string $categoriaId = '';

    public string $almacenId = '';

    public bool $stockBajo = false;

    public string $orden = 'created_at';

    public string $direccion = 'desc';

    public bool $formOpen = false;

    public string $mensaje = '';

    #[Locked]
    public ?int $editando = null;

    #[Locked]
    public ?int $detalle = null;

    /**
     * Producto existente o referencia del catálogo que coincide con el SKU
     * escaneado o buscado.
     *
     * @var array{origen: string, id?: int|null, codigo: string, nombre: string, marca?: ?string, presentacion?: ?string, categoria_sugerida?: ?string, descripcion?: ?string, empresa?: ?string}|null
     */
    #[Locked]
    public ?array $skuDuplicado = null;

    /**
     * Precio de venta orientativo y anonimizado (calculado entre empresas).
     *
     * @var array{valor: float, min: float, max: float, muestras: int}|null
     */
    #[Locked]
    public ?array $precioSugerido = null;

    public array $form = [];

    public array $imagenes = [];

    public array $imagenesExistentes = [];

    public array $imagenesGuardadas = [];

    public $video = null;

    public $archivo = null;

    public function boot(): void
    {
        Gate::authorize('comercial.productos.viewAny');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['busqueda', 'categoriaId', 'almacenId', 'stockBajo'], true)) {
            $this->resetPage();
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'categoriaId', 'almacenId', 'stockBajo');
        $this->resetPage();
    }

    public function ordenar(string $campo): void
    {
        $permitidos = ['nombre', 'categoria', 'descripcion', 'precio_venta', 'stock', 'estado'];
        if (! in_array($campo, $permitidos, true)) {
            return;
        }

        $this->direccion = $this->orden === $campo && $this->direccion === 'asc' ? 'desc' : 'asc';
        $this->orden = $campo;
        $this->resetPage();
    }

    public function nueva(): void
    {
        Gate::authorize('comercial.productos.create');
        $this->cerrar();
        $this->form = $this->formPorDefecto();
        $this->formOpen = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('comercial.productos.edit');
        $producto = $this->productos()->findOrFail($id);
        $this->cerrar();
        $this->editando = $producto->id;
        $this->form = $this->formDesdeProducto($producto);
        $this->imagenesGuardadas = collect(self::IMAGE_KEYS)
            ->filter(fn (string $key): bool => ! empty($producto->{$key}))
            ->mapWithKeys(fn (string $key): array => [$key => $producto->{$key}])
            ->all();
        $this->imagenesExistentes = $this->imagenesGuardadas;
        $this->formOpen = true;
    }

    public function ver(int $id): void
    {
        $this->detalle = $this->productos()->findOrFail($id)->id;
    }

    public function cerrarDetalle(): void
    {
        $this->reset('detalle');
    }

    public function cerrar(): void
    {
        $this->reset('formOpen', 'form', 'imagenes', 'imagenesExistentes', 'imagenesGuardadas', 'video', 'editando', 'detalle', 'skuDuplicado', 'precioSugerido');
        $this->resetValidation();
    }

    public function agregarVariante(): void
    {
        $this->form['variantes'][] = ['nombre' => '', 'tipo' => 'texto', 'valores' => ['']];
    }

    public function quitarVariante(int $index): void
    {
        unset($this->form['variantes'][$index]);
        $this->form['variantes'] = array_values($this->form['variantes']);
    }

    public function agregarValor(int $index): void
    {
        $this->form['variantes'][$index]['valores'][] = '';
    }

    public function quitarValor(int $index, int $valorIndex): void
    {
        unset($this->form['variantes'][$index]['valores'][$valorIndex]);
        $this->form['variantes'][$index]['valores'] = array_values($this->form['variantes'][$index]['valores']);
    }

    /** Genera las combinaciones de SKU a partir de las variantes elegidas. */
    public function regenerarSkus(): void
    {
        $combinaciones = [[]];
        $etiquetas = [[]];
        $varianteIds = array_values(array_filter($this->form['variante_ids'] ?? []));

        foreach ($varianteIds as $varianteId) {
            $variante = Variante::where('owner_id', auth()->user()->getOwnerId())
                ->with('valores')
                ->find($varianteId);
            if ($variante === null || $variante->valores->isEmpty()) {
                continue;
            }
            $nuevas = [];
            $nuevasEtiquetas = [];
            foreach ($combinaciones as $indice => $combinacion) {
                foreach ($variante->valores as $valor) {
                    $nuevas[] = [...$combinacion, (string) $valor->id];
                    $nuevasEtiquetas[] = [...$etiquetas[$indice], $valor->valor];
                }
            }
            $combinaciones = $nuevas;
            $etiquetas = $nuevasEtiquetas;
        }

        foreach ($this->form['variantes'] ?? [] as $i => $variante) {
            $valores = array_values(array_filter($variante['valores'] ?? []));
            if ($valores === []) {
                continue;
            }
            $nuevas = [];
            $nuevasEtiquetas = [];
            foreach ($combinaciones as $indice => $combinacion) {
                foreach ($valores as $j => $valor) {
                    $nuevas[] = [...$combinacion, "inline:{$i}:{$j}"];
                    $nuevasEtiquetas[] = [...$etiquetas[$indice], $valor];
                }
            }
            $combinaciones = $nuevas;
            $etiquetas = $nuevasEtiquetas;
        }

        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) ($this->form['nombre'] ?? 'producto')) ?: 'producto');
        $decimales = $this->decimalesMoneda();
        $this->form['skus'] = [];
        foreach ($combinaciones as $indice => $combinacion) {
            $this->form['skus'][] = [
                'sku' => $indice === 0 ? $base : $base.'-'.($indice + 1),
                'precio_venta' => ($this->form['precio_venta'] ?? '') === '' ? '' : $this->normalizarNumero($this->form['precio_venta'], $decimales),
                'precio_compra' => ($this->form['precio_compra'] ?? '') === '' ? '' : $this->normalizarNumero($this->form['precio_compra'], $decimales),
                'stock' => 0,
                'stock_minimo' => $this->normalizarCantidad($this->form['stock_minimo'] ?? 0),
                'almacen_id' => '',
                'variante_valores' => $combinacion,
                'etiqueta' => implode(' / ', $etiquetas[$indice]),
            ];
        }
    }

    /**
     * Recibe el SKU detectado por la cámara del dispositivo y busca coincidencias.
     */
    public function codigoEscaneado(string $codigo): void
    {
        $codigo = SkuNormalizer::display($codigo) ?? '';
        if ($codigo === '') {
            return;
        }

        $this->form['codigo'] = $codigo;
        $this->resetValidation('form.codigo');
        $this->buscarCodigo();
    }

    /** Busca el SKU en el catálogo local, referencias globales u Open Food Facts. */
    public function buscarCodigo(): void
    {
        $this->skuDuplicado = null;
        $this->precioSugerido = null;
        $this->resetValidation('form.codigo');

        $valorCodigo = $this->form['codigo'] ?? null;
        $codigo = SkuNormalizer::display(is_string($valorCodigo) ? $valorCodigo : null) ?? '';
        $this->form['codigo'] = $codigo;

        if ($codigo === '') {
            return;
        }

        $codigoNormalizado = SkuNormalizer::normalize($codigo);
        $ownerId = auth()->user()->getOwnerId();

        $producto = Producto::where('owner_id', $ownerId)
            ->with(['categoria', 'inventarios', 'productoVariantes', 'skus.valores.varianteValor'])
            ->where('codigo_normalizado', $codigoNormalizado)
            ->first();

        if ($producto === null) {
            $skuVariante = SkuVariante::where('owner_id', $ownerId)
                ->where('sku_normalizado', $codigoNormalizado)
                ->first();

            if ($skuVariante !== null) {
                $producto = Producto::where('owner_id', $ownerId)
                    ->with(['categoria', 'inventarios', 'productoVariantes', 'skus.valores.varianteValor'])
                    ->find($skuVariante->producto_id);
            }
        }

        if ($producto !== null) {
            if ($this->editando !== null && $producto->id === $this->editando) {
                return;
            }

            $this->skuDuplicado = [
                'origen' => 'empresa',
                'id' => $producto->id,
                'codigo' => $codigo,
                'nombre' => $producto->nombre,
                'marca' => $producto->marca,
                'presentacion' => $producto->presentacion,
                'descripcion' => $producto->descripcion,
                'empresa' => null,
            ];

            return;
        }

        $catalogo = app(SkuCatalogService::class);
        $referencia = $catalogo->buscarReferenciaGlobal($codigoNormalizado);

        if ($referencia !== null) {
            $privilegiado = auth()->user()->hasAnyRole(['Master', 'Super Admin']);

            $this->precioSugerido = $catalogo->precioSugerido($codigoNormalizado);
            $this->skuDuplicado = [
                'origen' => 'catalogo',
                'id' => null,
                'codigo' => $referencia->codigo ?: $codigo,
                'nombre' => $referencia->nombre,
                'marca' => $referencia->marca,
                'presentacion' => $referencia->presentacion,
                'categoria_sugerida' => $referencia->categoria_sugerida,
                'descripcion' => $referencia->descripcion,
                'empresa' => $privilegiado ? $catalogo->empresaReferencia($codigoNormalizado) : null,
            ];

            return;
        }

        if (preg_match('/^(?:\d{8}|\d{12,14})$/', $codigoNormalizado) === 1) {
            $resultado = app(OpenFoodFactsService::class)->buscarProductoPorEAN($codigoNormalizado);

            if ($resultado['error']) {
                $this->addError('form.codigo', 'No se pudo consultar Open Food Facts. Puedes completar el producto manualmente.');

                return;
            }

            if ($resultado['encontrado']) {
                $datos = $resultado['datos'] ?? [];
                $this->form['nombre'] = $datos['nombre'] ?? '';
                $this->form['marca'] = $datos['marca'] ?? '';
                $this->form['presentacion'] = $datos['formato'] ?? '';
                $this->form['descripcion'] = $datos['descripcion'] ?? '';
                $this->mensaje = 'Producto encontrado en Open Food Facts. Revisa los datos.';

                return;
            }
        }

        $this->addError('form.codigo', 'SKU no registrado. Puedes completar el producto manualmente.');
    }

    /**
     * Autocompleta el formulario con datos propios o con los datos maestros
     * sanitizados de una referencia compartida entre empresas.
     */
    public function autocompletarSkuDuplicado(): void
    {
        if ($this->skuDuplicado === null) {
            return;
        }

        $origen = (string) ($this->skuDuplicado['origen'] ?? 'empresa');
        $codigo = (string) ($this->skuDuplicado['codigo'] ?? '');

        if ($origen === 'catalogo') {
            $this->aplicarReferenciaCatalogo($this->skuDuplicado);
            $this->skuDuplicado = null;
            $this->resetValidation();
            $this->mensaje = 'Datos referenciales del SKU '.$codigo.' cargados. Revisa y completa el formulario.';

            return;
        }

        $id = $this->skuDuplicado['id'] ?? null;
        $producto = $id !== null
            ? Producto::where('owner_id', auth()->user()->getOwnerId())
                ->with(['categoria', 'inventarios', 'productoVariantes', 'skus.valores.varianteValor'])
                ->find($id)
            : null;

        if ($producto === null) {
            $this->ingresarSkuManualmente();

            return;
        }

        $this->aplicarProductoAlFormulario($producto, $codigo);
        $this->skuDuplicado = null;
        $this->resetValidation();
        $this->mensaje = 'Datos del SKU '.$codigo.' cargados.';
    }

    /**
     * Aplica al precio de venta la sugerencia orientativa anonimizada, si existe.
     */
    public function aplicarPrecioSugerido(): void
    {
        if ($this->precioSugerido === null || ! isset($this->precioSugerido['valor'])) {
            return;
        }

        $this->form['precio_venta'] = $this->normalizarNumero($this->precioSugerido['valor'], $this->decimalesMoneda());
        $this->mensaje = 'Precio sugerido aplicado. Puedes editarlo antes de guardar.';
    }

    /**
     * Cierra el aviso de SKU registrado manteniendo el código escaneado.
     */
    public function ingresarSkuManualmente(): void
    {
        $this->skuDuplicado = null;
        $this->precioSugerido = null;
        $this->resetValidation('form.codigo');
    }

    /**
     * @param  array<string, mixed>  $referencia
     */
    private function aplicarReferenciaCatalogo(array $referencia): void
    {
        $base = array_merge($this->formPorDefecto(), is_array($this->form) ? $this->form : []);

        $base['codigo'] = (string) ($referencia['codigo'] ?? '');
        $base['nombre'] = (string) ($referencia['nombre'] ?? '');
        $base['marca'] = (string) ($referencia['marca'] ?? '');
        $base['presentacion'] = (string) ($referencia['presentacion'] ?? '');
        $base['descripcion'] = (string) ($referencia['descripcion'] ?? '');

        $categoriaId = $this->categoriaPropiaPorNombre($referencia['categoria_sugerida'] ?? null);
        if ($categoriaId !== null) {
            $base['categoria_id'] = $categoriaId;
        }

        $this->form = $base;
    }

    private function categoriaPropiaPorNombre(?string $nombre): ?int
    {
        if ($nombre === null || trim($nombre) === '') {
            return null;
        }

        $buscado = mb_strtolower(trim($nombre));

        $categoria = Categoria::where('owner_id', auth()->user()->getOwnerId())
            ->where('tipo', 'producto')
            ->where('activo', true)
            ->get(['id', 'nombre'])
            ->first(fn (Categoria $categoria): bool => mb_strtolower(trim((string) $categoria->nombre)) === $buscado);

        return $categoria?->id;
    }

    private function aplicarProductoAlFormulario(Producto $producto, ?string $codigo = null): void
    {
        $decimales = $this->decimalesMoneda();
        $form = $this->formDesdeProducto($producto);
        $form['codigo'] = $codigo ?: ($producto->codigo ?? ($this->form['codigo'] ?? ''));

        $form['skus'] = $producto->skus->map(function ($sku) use ($producto, $decimales): array {
            $etiqueta = $sku->valores
                ->map(fn ($valor) => $valor->varianteValor?->valor)
                ->filter()
                ->implode(' / ');

            return [
                'sku' => $sku->sku,
                'precio_venta' => $this->normalizarNumero($sku->precio_venta ?? $producto->precio_venta, $decimales),
                'precio_compra' => $this->normalizarNumero($sku->precio_compra ?? $producto->precio_compra, $decimales),
                'stock' => $this->normalizarCantidad($sku->stock ?? 0, $producto),
                'stock_minimo' => $this->normalizarCantidad($sku->stock_minimo ?? $producto->stock_minimo ?? 0, $producto),
                'almacen_id' => '',
                'variante_valores' => $sku->valores->pluck('variante_valor_id')->filter()->values()->all(),
                'etiqueta' => $etiqueta !== '' ? $etiqueta : $sku->sku,
            ];
        })->all();

        $this->form = $form;
    }

    public function quitarImagenNueva(int $indice): void
    {
        unset($this->imagenes[$indice]);
        $this->imagenes = array_values($this->imagenes);
    }

    public function updatedImagenes(): void
    {
        $this->resetValidation('form.imagenes');
    }

    public function updatedVideo(): void
    {
        $this->resetValidation('form.video');
    }

    public function guardar(ProductoController $controller): void
    {
        Gate::authorize($this->editando === null
            ? 'comercial.productos.create'
            : 'comercial.productos.edit');

        $datos = $this->form;
        foreach (['activo', 'envio_gratis', 'envase_retornable', 'medida_pesable', 'mostrar_en_perfil', 'tiene_variantes'] as $booleano) {
            $datos[$booleano] = ! empty($datos[$booleano]) ? '1' : '0';
        }

        $envase = (string) ($datos['envase_producto_id'] ?? '');
        // "self" se resuelve en el controlador asignando el propio producto.
        if ($envase === 'self') {
            $datos['envase_producto_id'] = '';
        }

        $datos = $this->normalizarDatosFormulario($datos);

        // La petición sintética no pasa por ConvertEmptyStringsToNull.
        foreach (['codigo', 'marca', 'presentacion', 'categoria_id', 'fecha_vencimiento', 'tipo_envase', 'envase_producto_id', 'envio_gratis_comuna'] as $nullable) {
            if (($datos[$nullable] ?? '') === '') {
                $datos[$nullable] = null;
            }
        }

        $imagenesExistentes = [];
        if ($this->editando !== null) {
            foreach (self::IMAGE_KEYS as $key) {
                $path = $this->imagenesExistentes[$key] ?? null;
                if (is_string($path) && $path !== '') {
                    $imagenesExistentes[$key] = $path;
                }
            }
        }

        $nuevasImagenes = array_values(array_filter(
            $this->imagenes,
            fn ($archivo): bool => $archivo !== null,
        ));

        $espaciosLibres = array_values(array_diff(self::IMAGE_KEYS, array_keys($imagenesExistentes)));
        if (count($nuevasImagenes) > count($espaciosLibres)) {
            $this->addError('form.imagenes', 'Solo puedes subir hasta '.count($espaciosLibres).' imagen(es) más; hay un máximo de 5 imágenes por producto.');

            return;
        }

        $archivos = [];
        foreach ($nuevasImagenes as $indice => $archivo) {
            $archivos[$espaciosLibres[$indice]] = $archivo;
        }
        if ($this->video !== null) {
            $archivos['video'] = $this->video;
        }
        if ($this->editando !== null) {
            $datos['manage_images'] = '1';
            $datos['imagenes_existentes'] = $imagenesExistentes;
        }

        $request = Request::create('/productos', 'POST', $datos, [], $archivos);
        try {
            if ($this->editando === null) {
                $controller->crearProducto($request);
                $this->mensaje = 'Producto creado correctamente.';
            } else {
                $controller->actualizarProducto($request, $this->productos()->findOrFail($this->editando));
                $this->mensaje = 'Producto actualizado correctamente.';
            }
        } catch (ValidationException $error) {
            foreach ($error->errors() as $campo => $mensajes) {
                $destino = str_starts_with($campo, 'imagen') ? 'form.imagenes' : 'form.'.$campo;
                $this->addError($destino, implode(' ', (array) $mensajes));
            }

            return;
        }

        $this->cerrar();
        $this->resetPage();
    }

    public function eliminar(int $id, ProductoController $controller): void
    {
        Gate::authorize('comercial.productos.delete');
        $controller->eliminarProducto($this->productos()->findOrFail($id));
        $this->mensaje = 'Producto eliminado correctamente.';
        $this->resetPage();
    }

    public function importar(): void
    {
        Gate::authorize('comercial.productos.import');
        $this->validate(['archivo' => 'required|file|mimes:csv,txt,xlsx,xls|max:12288']);

        $request = Request::create('/productos/import', 'POST', [], [], ['archivo' => $this->archivo]);
        app(ProductoController::class)->importCsv($request);
        $this->reset('archivo');
        $this->resetPage();
        $this->mensaje = 'Importación completada.';
    }

    public function render(): View
    {
        $termino = mb_substr(trim($this->busqueda), 0, 120);
        $like = '%'.SearchHelper::escapeLike($termino).'%';
        $base = $this->productos();
        $filtrados = (clone $base)
            ->when($termino !== '', function (Builder $query) use ($like): void {
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('nombre', 'like', $like)
                        ->orWhere('codigo', 'like', $like)
                        ->orWhere('descripcion', 'like', $like);
                });
            })
            ->when($this->categoriaId !== '', fn (Builder $query): Builder => $query->where('categoria_id', (int) $this->categoriaId))
            ->when($this->almacenId !== '', fn (Builder $query): Builder => $query->whereHas('inventarios', fn (Builder $query): Builder => $query->where('almacen_id', (int) $this->almacenId)))
            ->when($this->stockBajo, fn (Builder $query): Builder => $query->whereHas('inventario', fn (Builder $query): Builder => $query->whereColumn('cantidad', '<=', 'cantidad_minima')));

        $orden = in_array($this->orden, ['nombre', 'categoria', 'descripcion', 'precio_venta', 'stock', 'estado'], true)
            ? $this->orden
            : 'created_at';
        $direccion = $this->direccion === 'desc' ? 'desc' : 'asc';

        if ($orden === 'categoria') {
            $filtrados->orderBy(
                Categoria::query()->select('nombre')->whereColumn('categorias.id', 'productos.categoria_id'),
                $direccion,
            );
        } elseif ($orden === 'stock') {
            $filtrados->orderBy(
                Inventario::query()->selectRaw('COALESCE(SUM(cantidad), 0)')->whereColumn('inventarios.producto_id', 'productos.id'),
                $direccion,
            );
        } elseif ($orden !== 'created_at') {
            $columna = $orden === 'estado' ? 'productos.activo' : 'productos.'.$orden;
            $filtrados->orderBy($columna, $direccion);
        } else {
            $filtrados->orderBy('productos.created_at', 'desc');
        }
        $filtrados->orderBy('productos.id');

        $ownerId = auth()->user()->getOwnerId();

        return view('livewire.productos.index', [
            'productos' => $filtrados->paginate(15),
            'categorias' => Categoria::where('tipo', 'producto')->where('activo', true)->where('owner_id', $ownerId)->orderBy('nombre')->get(),
            'almacenes' => Almacen::where('activo', true)->where('owner_id', $ownerId)->orderBy('nombre')->get(),
            'productosEnvase' => Producto::where('owner_id', $ownerId)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'codigo']),
            'variantesDisponibles' => Variante::with('valores')->where('owner_id', $ownerId)->where('activo', true)->get(),
            'productoDetalle' => $this->detalle === null ? null : $this->productos()
                ->with(['categoria', 'inventarios.almacen', 'variantes.inventarios.almacen', 'envaseProducto', 'skus.valores.varianteValor'])
                ->find($this->detalle),
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Productos', 'href' => route('productos.index')]],
        ]);
    }

    private function productos(): Builder
    {
        return Producto::with(['categoria', 'inventario.almacen', 'inventarios.almacen', 'envaseProducto', 'skus.valores.varianteValor'])
            ->where('owner_id', auth()->user()->getOwnerId())
            ->whereNull('parent_id');
    }

    /** @return array<string, mixed> */
    private function formPorDefecto(): array
    {
        return [
            'codigo' => '', 'nombre' => '', 'descripcion' => '', 'marca' => '', 'presentacion' => '', 'categoria_id' => '',
            'precio_compra' => 0, 'precio_venta' => 0, 'comision_cajero_por_unidad' => 0,
            'envio_gratis' => false, 'envio_gratis_comuna' => '', 'precio_envio' => 0,
            'stock_minimo' => 0, 'fecha_vencimiento' => '', 'stock' => 0,
            'warehouse_ids' => [], 'unidad_medida' => 'unidad', 'activo' => true,
            'envase_retornable' => false, 'envase_producto_id' => '', 'medida_pesable' => false,
            'tipo_medida' => 'unidad', 'cantidad_medida' => 0, 'tipo_envase' => '',
            'mostrar_en_perfil' => false, 'contenido_por_unidad' => 0, 'peso_base' => 0,
            'tiene_variantes' => false, 'variante_ids' => [], 'variantes' => [], 'skus' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function formDesdeProducto(Producto $producto): array
    {
        $decimales = $this->decimalesMoneda();
        $form = $this->formPorDefecto();
        foreach (array_keys($form) as $campo) {
            if (in_array($campo, ['warehouse_ids', 'variante_ids', 'variantes', 'skus'], true)) {
                continue;
            }
            $valor = $producto->{$campo};
            if (in_array($campo, ['precio_compra', 'precio_venta', 'comision_cajero_por_unidad'], true)) {
                $valor = $this->normalizarNumero($valor ?? 0, $decimales);
            } elseif (in_array($campo, ['stock', 'stock_minimo'], true)) {
                $valor = $this->normalizarCantidad($valor ?? 0, $producto);
            } elseif (in_array($campo, ['cantidad_medida', 'contenido_por_unidad', 'peso_base'], true)) {
                $valor = $this->normalizarCantidad($valor ?? 0, $producto, true);
            }
            $form[$campo] = $valor;
        }
        $form['fecha_vencimiento'] = $producto->fecha_vencimiento?->format('Y-m-d') ?? '';
        $form['categoria_id'] = $producto->categoria_id ?? '';
        $form['envase_producto_id'] = $producto->envase_producto_id ?? '';
        $form['envio_gratis_comuna'] = $producto->envio_gratis_comuna ?? '';
        $form['tipo_envase'] = $producto->tipo_envase ?? '';
        $form['unidad_medida'] = $producto->unidad_medida ?? 'unidad';
        $form['descripcion'] = $producto->descripcion ?? '';
        $form['marca'] = $producto->marca ?? '';
        $form['presentacion'] = $producto->presentacion ?? '';
        $form['warehouse_ids'] = $producto->inventarios->pluck('almacen_id')->filter()->values()->all();
        $form['variante_ids'] = $producto->productoVariantes->pluck('variante_id')->filter()->values()->all();
        $form['activo'] = (bool) $producto->activo;
        $form['mostrar_en_perfil'] = (bool) $producto->mostrar_en_perfil;
        $form['tiene_variantes'] = (bool) $producto->tiene_variantes;
        $form['envase_retornable'] = (bool) $producto->envase_retornable;
        $form['medida_pesable'] = (bool) $producto->medida_pesable;

        return $form;
    }

    private function decimalesMoneda(): int
    {
        return Currency::fromCountry(auth()->user()->country ?? 'CL')->decimals();
    }

    private function normalizarNumero(mixed $valor, int $decimales = 0): int|float
    {
        if ($decimales === 0) {
            // Para monedas sin decimales (CLP) se descartan los centavos en
            // lugar de redondear: 1599,98 debe quedar como 1599.
            return (int) ((float) $valor);
        }

        $redondeado = round((float) $valor, $decimales);

        return $redondeado == (int) $redondeado ? (int) $redondeado : $redondeado;
    }

    private function normalizarCantidad(mixed $valor, ?Producto $producto = null, bool $permitirDecimal = false): int|float
    {
        $esPesable = $permitirDecimal || ($producto !== null
            && ($producto->medida_pesable || in_array($producto->unidad_medida, ['kg', 'lt'], true)));
        $numero = (float) $valor;

        if (! $esPesable || $numero == (int) $numero) {
            return max(0, (int) $numero);
        }

        return max(0, round($numero, 3));
    }

    /**
     * Redondea precios y cantidades antes de enviarlos al controlador.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarDatosFormulario(array $datos): array
    {
        $decimales = $this->decimalesMoneda();
        $esPesable = ! empty($datos['medida_pesable'])
            || in_array($datos['unidad_medida'] ?? 'unidad', ['kg', 'lt'], true);

        foreach (['precio_compra', 'precio_venta', 'comision_cajero_por_unidad', 'precio_envio'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== '' && $datos[$campo] !== null) {
                $datos[$campo] = $this->normalizarNumero($datos[$campo], $decimales);
            }
        }

        foreach (['stock', 'stock_minimo'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== '' && $datos[$campo] !== null) {
                $datos[$campo] = $this->normalizarCantidad($datos[$campo], null, $esPesable);
            }
        }

        foreach ($datos['skus'] ?? [] as $indice => $sku) {
            if (! is_array($sku)) {
                continue;
            }

            foreach (['precio_venta', 'precio_compra'] as $campo) {
                if (($sku[$campo] ?? '') !== '' && ($sku[$campo] ?? null) !== null) {
                    $datos['skus'][$indice][$campo] = $this->normalizarNumero($sku[$campo], $decimales);
                }
            }

            foreach (['stock', 'stock_minimo'] as $campo) {
                if (($sku[$campo] ?? '') !== '' && ($sku[$campo] ?? null) !== null) {
                    $datos['skus'][$indice][$campo] = $this->normalizarCantidad($sku[$campo], null, $esPesable);
                }
            }
        }

        return $datos;
    }
}
