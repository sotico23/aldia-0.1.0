<?php

namespace App\Http\Controllers\Backend;

use App\Exports\ProductosExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HasBulkOperations;
use App\Imports\ProductosImport;
use App\Livewire\Productos\Index as ProductosIndex;
use App\Models\Almacen;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\PublicProfile;
use App\Models\SkuVariante;
use App\Models\SkuVarianteValor;
use App\Models\Variante;
use App\Models\VarianteValor;
use App\Support\SkuNormalizer;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class ProductoController extends Controller implements HasMiddleware
{
    use HasBulkOperations;

    private const IMAGE_KEYS = ['imagen', 'imagen2', 'imagen3', 'imagen4', 'imagen5'];

    private const MAX_IMAGE_KB = 5120;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:comercial.productos.create', only: ['create', 'store']),
            new Middleware('permission:comercial.productos.edit', only: ['edit', 'update']),
            new Middleware('permission:comercial.productos.delete', only: ['destroy']),
            new Middleware('permission:comercial.productos.export', only: ['exportCsv', 'exportExcel']),
            new Middleware('permission:comercial.productos.import', only: ['importCsv', 'importExcel']),
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function imageValidationRules(): array
    {
        $rules = [];

        foreach (self::IMAGE_KEYS as $key) {
            $rules[$key] = [
                'nullable',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif,image/avif,image/heic,image/heif',
                'max:'.self::MAX_IMAGE_KB,
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function imageValidationMessages(): array
    {
        $messages = [];

        foreach (self::IMAGE_KEYS as $index => $key) {
            $label = $index === 0
                ? 'La imagen principal'
                : 'La imagen '.($index + 1);

            $messages[$key.'.file'] = "{$label} debe ser un archivo válido.";
            $messages[$key.'.mimetypes'] = "{$label} debe ser JPG, PNG, WEBP, GIF, AVIF o HEIC.";
            $messages[$key.'.mimes'] = "{$label} debe ser JPG, PNG, WEBP, GIF, AVIF o HEIC.";
            $messages[$key.'.max'] = "{$label} no debe superar los 5 MB.";
        }

        return $messages;
    }

    private function skuVariantValueValidationRule(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request): void {
            if (is_numeric($value) && (int) $value > 0) {
                if (VarianteValor::query()->whereKey((int) $value)->exists()) {
                    return;
                }

                $fail('El valor de variante seleccionado no existe.');

                return;
            }

            if (is_string($value) && preg_match('/^inline:(\d+):(\d+)$/', $value, $matches) === 1) {
                $inlineValue = $request->input("variantes.{$matches[1]}.valores.{$matches[2]}");

                if (is_string($inlineValue) && trim($inlineValue) !== '') {
                    return;
                }
            }

            $fail('El valor de variante seleccionado no es válido.');
        };
    }

    /**
     * @return array<string, string>
     */
    private function storeUploadedImages(Request $request): array
    {
        $images = [];

        foreach (self::IMAGE_KEYS as $key) {
            if ($request->hasFile($key)) {
                $images[$key] = $request->file($key)->store('productos', 'public');
            }
        }

        return $images;
    }

    /**
     * Synchronize the product stock with the inventories of its associated warehouses.
     *
     * When a stock value is provided, every selected warehouse receives that value so
     * the master stock and the warehouse inventory stay aligned.
     *
     * @param  array<int, int|string>  $warehouseIds
     */
    private function syncWarehouseInventory(Producto $producto, array $warehouseIds, ?float $stock, float $stockMinimo): void
    {
        $ownerId = (int) Auth::user()->getOwnerId();

        DB::transaction(function () use ($producto, $warehouseIds, $stock, $stockMinimo, $ownerId) {
            $warehouseIds = array_values(array_filter($warehouseIds, fn ($warehouseId) => filled($warehouseId)));

            $currentInventarios = $producto->inventarios()->get()->keyBy('almacen_id');

            if ($warehouseIds === []) {
                $warehouseIds = $currentInventarios->keys()->filter()->values()->all();
            }

            if ($warehouseIds === [] && $stock !== null) {
                $defaultWarehouseId = Almacen::where('owner_id', $ownerId)
                    ->where('activo', true)
                    ->orderBy('id')
                    ->value('id');

                if ($defaultWarehouseId) {
                    $warehouseIds = [$defaultWarehouseId];
                }
            }

            $syncData = [];

            foreach ($warehouseIds as $warehouseId) {
                $inventario = $currentInventarios->get($warehouseId);

                $syncData[$warehouseId] = [
                    'cantidad' => $stock ?? (float) ($inventario?->cantidad ?? 0),
                    'cantidad_minima' => $stockMinimo,
                    'owner_id' => $ownerId,
                ];
            }

            $producto->warehouses()->sync($syncData);
        });
    }

    public function getExportClass(array $filters): object
    {
        return new ProductosExport($filters);
    }

    public function getImportClass(): object
    {
        return new ProductosImport;
    }

    public function show(Producto $producto): InertiaResponse
    {
        $producto->load(['categoria', 'inventario.almacen', 'variantes.inventarios.almacen']);

        return Inertia::render('Backend/Productos/Show', [
            'producto' => $producto,
        ]);
    }

    public function ver(Producto $producto): InertiaResponse
    {
        $producto->load(['categoria', 'inventario.almacen', 'variantes.inventarios.almacen']);

        return Inertia::render('Backend/Productos/Show', [
            'producto' => $producto,
        ]);
    }

    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('productos.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(ProductosIndex::class)();
    }

    public function store(Request $request): RedirectResponse
    {
        $this->crearProducto($request);

        return redirect()->route('productos.index');
    }

    public function crearProducto(Request $request): Producto
    {
        $ownerId = Auth::user()->getOwnerId();

        if ($request->exists('codigo')) {
            $request->merge(['codigo' => SkuNormalizer::display(is_string($request->input('codigo')) ? $request->input('codigo') : null)]);
        }

        $validated = $request->validate([
            'codigo' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($ownerId): void {
                    $normalizado = SkuNormalizer::normalize(is_string($value) ? $value : null);
                    if ($normalizado === '') {
                        return;
                    }

                    $existe = Producto::withTrashed()
                        ->where('owner_id', $ownerId)
                        ->where('codigo_normalizado', $normalizado)
                        ->exists();

                    if ($existe) {
                        $fail('El código / SKU ya está registrado en esta empresa.');
                    }
                },
            ],
            'nombre' => 'required|string|max:255',
            'descripcion' => 'nullable|string',
            'marca' => 'nullable|string|max:120',
            'presentacion' => 'nullable|string|max:160',
            'categoria_id' => 'nullable|exists:categorias,id',
            'precio_compra' => 'required|numeric|min:0',
            'precio_venta' => 'required|numeric|min:0',
            'envio_gratis' => ['sometimes', 'boolean'],
            'envio_gratis_comuna' => ['nullable', 'string', 'max:100'],
            'precio_envio' => ['sometimes', 'integer', 'min:0', 'max:99999999'],
            'comision_cajero_por_unidad' => 'nullable|numeric|min:0',
            'stock_minimo' => 'required|integer|min:0',
            'fecha_vencimiento' => 'nullable|date',
            'stock' => 'required|integer|min:0',
            'warehouse_ids' => 'nullable|array',
            'warehouse_ids.*' => 'exists:almacenes,id',
            'unidad_medida' => 'nullable|in:unidad,kg,lt',
            'envase_retornable' => 'boolean',
            'envase_producto_id' => 'nullable|integer|exists:productos,id',
            'tipo_envase' => 'nullable|string',
            'activo' => 'boolean',
            'medida_pesable' => 'boolean',
            'tipo_medida' => 'nullable|in:unidad,kilo,litro',
            'cantidad_medida' => 'nullable|numeric|min:0',
            'contenido_por_unidad' => 'nullable|numeric|min:0',
            'peso_base' => 'nullable|numeric|min:0',
            ...$this->imageValidationRules(),
            'video' => 'nullable|mimes:mp4,webm,ogv|max:10240',
            'mostrar_en_perfil' => 'boolean',
            'tiene_variantes' => 'boolean',
            // New variant system (System B)
            'variante_ids' => 'nullable|array',
            'variante_ids.*' => 'exists:variantes,id',
            'variantes' => 'nullable|array',
            'variantes.*.nombre' => 'required|string|max:255',
            'variantes.*.tipo' => 'required|in:texto,color,numero',
            'variantes.*.valores' => 'required|array|min:1',
            'variantes.*.valores.*' => 'required|string|max:255',
            'skus' => [
                'nullable',
                'array',
                Rule::requiredIf(fn () => $request->boolean('tiene_variantes') && ($request->filled('variante_ids') || $request->filled('variantes'))),
            ],
            'skus.*.sku' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($ownerId, $request): void {
                    $normalizado = SkuNormalizer::normalize(is_string($value) ? $value : null);
                    if ($normalizado === '') {
                        return;
                    }

                    $skus = $request->input('skus', []);
                    $repetidos = collect(is_array($skus) ? $skus : [])
                        ->pluck('sku')
                        ->map(fn ($sku) => SkuNormalizer::normalize(is_string($sku) ? $sku : null))
                        ->filter()
                        ->countBy();

                    if (($repetidos[$normalizado] ?? 0) > 1) {
                        $fail('El SKU se repite en las combinaciones de variantes.');

                        return;
                    }

                    $existe = SkuVariante::where('owner_id', $ownerId)
                        ->where('sku_normalizado', $normalizado)
                        ->exists();

                    if ($existe) {
                        $fail('El SKU ya está registrado en esta empresa.');
                    }
                },
            ],
            'skus.*.precio_venta' => 'nullable|numeric|min:0',
            'skus.*.precio_compra' => 'nullable|numeric|min:0',
            'skus.*.stock' => 'nullable|numeric|min:0',
            'skus.*.stock_minimo' => 'nullable|numeric|min:0',
            'skus.*.almacen_id' => 'nullable|exists:almacenes,id',
            'skus.*.variante_valores' => 'required|array',
            'skus.*.variante_valores.*' => ['required', $this->skuVariantValueValidationRule($request)],
            'skus.*.imagen' => ['nullable', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MAX_IMAGE_KB],
            // Legacy System A (deprecated - kept for existing products)
            'variantes_legacy' => 'nullable|array',
            'variantes_legacy.*.talla' => 'required|string',
            'variantes_legacy.*.codigo' => 'nullable|string',
            'variantes_legacy.*.stock' => 'nullable|numeric|min:0',
            'variantes_legacy.*.almacen_id' => 'nullable|exists:almacenes,id',
        ], $this->imageValidationMessages());

        // Validación para productos con envase retornable (cilindros de gas)
        // Nota: Se permite que sean medibles (medida_pesable = true) si el usuario lo configura así
        // para poder registrar peso (ej. 45kg para recargas de gas).
        if ($validated['envase_retornable'] ?? false) {
            if (empty($validated['envase_producto_id'])) {
                return back()->withErrors(['envase_producto_id' => 'Debe seleccionar un envase/retornable asociado para productos retornables.'])->withInput();
            }

            // Si NO es medible, forzar valores por defecto para recargas de gas estándar
            if (! ($validated['medida_pesable'] ?? false)) {
                $validated['unidad_medida'] = 'unidad';
                $validated['tipo_medida'] = 'unidad';
            }
        }

        if (empty($request->envase_producto_id) || $request->envase_producto_id === 'none') {
            $request->merge(['envase_producto_id' => null]);
        }

        $data = array_merge($validated, [
            'owner_id' => $ownerId,
            'user_id' => Auth::id(),
        ]);

        $publicProfile = PublicProfile::where('user_id', Auth::user()->getOwnerId())->first();
        if ($publicProfile) {
            $data['public_profile_id'] = $publicProfile->id;
        }

        if (! isset($data['unidad_medida']) || empty($data['unidad_medida'])) {
            $data['unidad_medida'] = 'unidad';
        }

        if (! isset($data['medida_pesable'])) {
            $data['medida_pesable'] = false;
        }

        if (in_array($data['unidad_medida'], ['kg', 'lt'], true)) {
            $data['medida_pesable'] = true;
        }

        if (! isset($data['tipo_medida']) || empty($data['tipo_medida'])) {
            $data['tipo_medida'] = 'unidad';
        }

        if (! isset($data['cantidad_medida'])) {
            $data['cantidad_medida'] = 0;
        }

        $stock = $validated['stock'];
        $warehouseIds = $validated['warehouse_ids'] ?? [];

        unset($data['stock'], $data['warehouse_ids'], $data['variante_ids'], $data['variantes'], $data['skus'], $data['variantes_legacy']);

        $imagenes = $this->storeUploadedImages($request);

        if ($request->hasFile('video')) {
            $imagenes['video'] = $request->file('video')->store('productos/videos', 'public');
        }

        $producto = Producto::create(array_merge($data, $imagenes));

        // New variant system (System B)
        if ($request->boolean('tiene_variantes') && (! empty($validated['skus']) || ! empty($validated['variante_ids']) || ! empty($validated['variantes']))) {
            $ownerId = Auth::user()->getOwnerId();
            $varianteIds = $validated['variante_ids'] ?? [];
            $inlineValueIds = [];

            // Create inline variant types
            foreach ($validated['variantes'] ?? [] as $variantIndex => $vData) {
                $variante = Variante::create([
                    'owner_id' => $ownerId,
                    'nombre' => $vData['nombre'],
                    'tipo' => $vData['tipo'],
                ]);
                foreach ($vData['valores'] as $valueIndex => $valor) {
                    $varianteValor = VarianteValor::create([
                        'variante_id' => $variante->id,
                        'valor' => $valor,
                    ]);
                    $inlineValueIds["inline:{$variantIndex}:{$valueIndex}"] = $varianteValor->id;
                }
                $varianteIds[] = $variante->id;
            }

            // Link variant types to product
            foreach ($varianteIds as $vid) {
                ProductoVariante::create([
                    'owner_id' => $ownerId,
                    'producto_id' => $producto->id,
                    'variante_id' => $vid,
                ]);
            }

            // Create SKUs
            foreach ($validated['skus'] ?? [] as $skuIndex => $skuData) {
                $skuImage = $request->file("skus.{$skuIndex}.imagen");
                $sku = SkuVariante::create([
                    'producto_id' => $producto->id,
                    'sku' => $skuData['sku'],
                    'imagen' => $skuImage?->store('productos/variantes', 'public'),
                    'precio_venta' => $skuData['precio_venta'] ?? null,
                    'precio_compra' => $skuData['precio_compra'] ?? null,
                    'stock' => $skuData['stock'] ?? 0,
                    'stock_minimo' => $skuData['stock_minimo'] ?? 0,
                ]);

                $almacenSkuId = $skuData['almacen_id'] ?? ($warehouseIds[0] ?? null);
                if ($almacenSkuId) {
                    $producto->inventarios()->create([
                        'cantidad' => $skuData['stock'] ?? 0,
                        'cantidad_minima' => $skuData['stock_minimo'] ?? $validated['stock_minimo'],
                        'almacen_id' => $almacenSkuId,
                    ]);
                }

                foreach ($skuData['variante_valores'] as $vvId) {
                    SkuVarianteValor::create([
                        'sku_variante_id' => $sku->id,
                        'variante_valor_id' => $inlineValueIds[$vvId] ?? (int) $vvId,
                    ]);
                }
            }
        } elseif ($request->boolean('tiene_variantes') && $request->filled('variantes_legacy')) {
            // Legacy System A (deprecated)
            foreach ($request->variantes_legacy as $varianteData) {
                $child = Producto::create(array_merge($data, [
                    'codigo' => $varianteData['codigo'] ?? ($producto->codigo ? $producto->codigo.'-'.strtoupper($varianteData['talla']) : null),
                    'nombre' => $producto->nombre.' - '.strtoupper($varianteData['talla']),
                    'talla' => $varianteData['talla'],
                    'tiene_variantes' => false,
                    'parent_id' => $producto->id,
                ]));

                $child->inventarios()->create([
                    'cantidad' => $varianteData['stock'] ?? 0,
                    'cantidad_minima' => $validated['stock_minimo'],
                    'almacen_id' => $varianteData['almacen_id'] ?? ($warehouseIds[0] ?? null),
                ]);
            }
        } else {
            DB::transaction(function () use ($producto, $warehouseIds, $stock, $validated) {
                $ownerId = Auth::user()->getOwnerId();
                $syncData = [];
                foreach ($warehouseIds as $wId) {
                    $syncData[$wId] = [
                        'cantidad' => $stock,
                        'cantidad_minima' => $validated['stock_minimo'],
                        'owner_id' => $ownerId,
                    ];
                }
                $producto->warehouses()->sync($syncData);
            });
        }

        if ($request->boolean('envase_retornable') && is_null($request->envase_producto_id)) {
            $producto->update(['envase_producto_id' => $producto->id]);
        }

        return $producto;
    }

    public function update(Request $request, Producto $producto): RedirectResponse
    {
        $this->actualizarProducto($request, $producto);

        return redirect()->route('productos.index');
    }

    public function actualizarProducto(Request $request, Producto $producto): void
    {
        $ownerId = $producto->owner_id ?: Auth::user()->getOwnerId();

        if ($request->exists('codigo')) {
            $request->merge(['codigo' => SkuNormalizer::display(is_string($request->input('codigo')) ? $request->input('codigo') : null)]);
        }

        $validated = $request->validate([
            'codigo' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($ownerId, $producto): void {
                    $normalizado = SkuNormalizer::normalize(is_string($value) ? $value : null);
                    if ($normalizado === '') {
                        return;
                    }

                    $existe = Producto::withTrashed()
                        ->where('owner_id', $ownerId)
                        ->where('codigo_normalizado', $normalizado)
                        ->where('id', '!=', $producto->id)
                        ->exists();

                    if ($existe) {
                        $fail('El código / SKU ya está registrado en esta empresa.');
                    }
                },
            ],
            'nombre' => 'nullable|string|max:255',
            'descripcion' => 'nullable|string|present',
            'marca' => 'nullable|string|max:120',
            'presentacion' => 'nullable|string|max:160',
            'categoria_id' => 'nullable|exists:categorias,id',
            'precio_compra' => 'nullable|numeric|min:0',
            'precio_venta' => 'nullable|numeric|min:0',
            'envio_gratis' => ['sometimes', 'boolean'],
            'envio_gratis_comuna' => ['nullable', 'string', 'max:100'],
            'precio_envio' => ['sometimes', 'integer', 'min:0', 'max:99999999'],
            'comision_cajero_por_unidad' => 'nullable|numeric|min:0',
            'stock_minimo' => 'nullable|numeric|min:0',
            'fecha_vencimiento' => 'nullable|date',
            'stock' => 'nullable|numeric|min:0',
            'warehouse_ids' => 'nullable|array',
            'warehouse_ids.*' => 'exists:almacenes,id',
            'unidad_medida' => 'nullable|in:unidad,kg,lt',
            'envase_retornable' => 'nullable|boolean',
            'envase_producto_id' => 'nullable|integer|exists:productos,id',
            'tipo_envase' => 'nullable|string',
            'activo' => 'nullable|boolean',
            'medida_pesable' => 'nullable|boolean',
            'tipo_medida' => 'nullable|in:unidad,kilo,litro',
            'cantidad_medida' => 'nullable|numeric|min:0',
            'contenido_por_unidad' => 'nullable|numeric|min:0',
            'peso_base' => 'nullable|numeric|min:0',
            ...$this->imageValidationRules(),
            'manage_images' => 'nullable|boolean',
            'imagenes_existentes' => 'nullable|array',
            'imagenes_existentes.*' => 'nullable|string|max:2048',
            'video' => 'nullable|mimes:mp4,webm,ogv|max:10240',
            'mostrar_en_perfil' => 'nullable|boolean',
            'tiene_variantes' => 'nullable|boolean',
            // New variant system (System B)
            'variante_ids' => 'nullable|array',
            'variante_ids.*' => 'exists:variantes,id',
            'variantes' => 'nullable|array',
            'variantes.*.nombre' => 'required|string|max:255',
            'variantes.*.tipo' => 'required|in:texto,color,numero',
            'variantes.*.valores' => 'required|array|min:1',
            'variantes.*.valores.*' => 'required|string|max:255',
            'skus' => [
                'nullable',
                'array',
                Rule::requiredIf(fn () => $request->boolean('tiene_variantes') && ($request->filled('variante_ids') || $request->filled('variantes'))),
            ],
            'skus.*.sku' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, Closure $fail) use ($ownerId, $request, $producto): void {
                    $normalizado = SkuNormalizer::normalize(is_string($value) ? $value : null);
                    if ($normalizado === '') {
                        return;
                    }

                    $skus = $request->input('skus', []);
                    $repetidos = collect(is_array($skus) ? $skus : [])
                        ->pluck('sku')
                        ->map(fn ($sku) => SkuNormalizer::normalize(is_string($sku) ? $sku : null))
                        ->filter()
                        ->countBy();

                    if (($repetidos[$normalizado] ?? 0) > 1) {
                        $fail('El SKU se repite en las combinaciones de variantes.');

                        return;
                    }

                    $existe = SkuVariante::where('owner_id', $ownerId)
                        ->where('sku_normalizado', $normalizado)
                        ->where('producto_id', '!=', $producto->id)
                        ->exists();

                    if ($existe) {
                        $fail('El SKU ya está registrado en esta empresa.');
                    }
                },
            ],
            'skus.*.precio_venta' => 'nullable|numeric|min:0',
            'skus.*.precio_compra' => 'nullable|numeric|min:0',
            'skus.*.stock' => 'nullable|numeric|min:0',
            'skus.*.stock_minimo' => 'nullable|numeric|min:0',
            'skus.*.almacen_id' => 'nullable|exists:almacenes,id',
            'skus.*.id' => ['nullable', 'integer', Rule::exists('sku_variantes', 'id')->where('producto_id', $producto->id)],
            'skus.*.variante_valores' => 'required|array',
            'skus.*.variante_valores.*' => ['required', $this->skuVariantValueValidationRule($request)],
            'skus.*.imagen' => ['nullable', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MAX_IMAGE_KB],
            // Legacy System A (deprecated - kept for existing products)
            'variantes_legacy' => 'nullable|array',
            'variantes_legacy.*.talla' => 'required|string',
            'variantes_legacy.*.codigo' => 'nullable|string',
            'variantes_legacy.*.stock' => 'nullable|numeric|min:0',
            'variantes_legacy.*.almacen_id' => 'nullable|exists:almacenes,id',
        ], $this->imageValidationMessages());

        if (empty($request->envase_producto_id) || $request->envase_producto_id === 'none') {
            $request->merge(['envase_producto_id' => null]);
        }

        if (in_array($validated['unidad_medida'] ?? $producto->unidad_medida, ['kg', 'lt'], true)) {
            $validated['medida_pesable'] = true;
        }

        // Validar configuración de recargas de gas (cilindros retornables)
        // Se permite que sean medibles (medida_pesable = true) si el usuario lo configura así
        // para poder registrar peso (ej. 45kg para recargas de gas).
        if (($validated['envase_retornable'] ?? false) && ($validated['envase_producto_id'] ?? null)) {
            // Si NO es medible, forzar valores por defecto para recargas de gas estándar
            if (! ($validated['medida_pesable'] ?? false)) {
                $validated['unidad_medida'] = 'unidad';
                $validated['tipo_medida'] = 'unidad';
                $validated['medida_pesable'] = false;
            }
        }

        $publicProfile = PublicProfile::where('user_id', Auth::user()->getOwnerId())->first();

        $updateData = array_intersect_key($validated, array_flip([
            'codigo', 'nombre', 'descripcion', 'marca', 'presentacion', 'categoria_id', 'precio_compra',
            'envio_gratis', 'envio_gratis_comuna', 'precio_envio',
            'precio_venta', 'comision_cajero_por_unidad', 'stock_minimo', 'fecha_vencimiento', 'activo', 'unidad_medida',
            'envase_retornable', 'envase_producto_id', 'tipo_envase', 'medida_pesable',
            'tipo_medida', 'cantidad_medida', 'mostrar_en_perfil',
            'contenido_por_unidad', 'peso_base',
        ]));

        $updateData['public_profile_id'] = $publicProfile?->id;

        $manageImages = $request->boolean('manage_images');

        $keptImages = [];

        if ($manageImages) {
            foreach ($request->input('imagenes_existentes', []) as $key => $path) {
                if (is_string($path) && $path !== '') {
                    $keptImages[$key] = $path;
                }
            }
        }

        foreach (self::IMAGE_KEYS as $key) {
            if ($request->hasFile($key)) {
                $keptImages[$key] = $request->file($key)->store('productos', 'public');
            }
        }

        foreach (self::IMAGE_KEYS as $key) {
            if (! $manageImages) {
                continue;
            }

            $existingPath = $producto->{$key} ?: null;
            $newPath = $keptImages[$key] ?? null;

            if ($newPath === null) {
                if ($existingPath) {
                    Storage::disk('public')->delete($existingPath);
                }

                $updateData[$key] = null;

                continue;
            }

            if ($existingPath && $existingPath !== $newPath) {
                Storage::disk('public')->delete($existingPath);
            }

            $updateData[$key] = $newPath;
        }

        if ($request->hasFile('video')) {
            if ($producto->video) {
                Storage::disk('public')->delete($producto->video);
            }
            $updateData['video'] = $request->file('video')->store('productos/videos', 'public');
        }

        $updateDataFiltered = array_filter($updateData, fn ($key) => ! in_array($key, ['_stock_update', '_stock_minimo_update', '_almacen_id_update']), ARRAY_FILTER_USE_KEY);

        if (! empty($updateDataFiltered)) {
            $producto->update($updateDataFiltered);
        }

        foreach (self::IMAGE_KEYS as $key) {
            unset($updateDataFiltered[$key]);
        }

        // Handle variant changes
        if ($request->boolean('tiene_variantes') && (! empty($validated['variante_ids']) || ! empty($validated['variantes']) || ! empty($validated['skus']))) {
            $ownerId = Auth::user()->getOwnerId();
            $existingSkuImages = $producto->skus()->pluck('imagen', 'id')->filter()->all();
            $usedSkuImages = [];

            // Clear existing SKUs and variant links
            $producto->skus()->each(function ($sku) {
                $sku->valores()->delete();
                $sku->delete();
            });
            $producto->productoVariantes()->delete();

            // Create inline variant types
            $varianteIds = $validated['variante_ids'] ?? [];
            $inlineValueIds = [];
            foreach ($validated['variantes'] ?? [] as $variantIndex => $vData) {
                $variante = Variante::create([
                    'owner_id' => $ownerId,
                    'nombre' => $vData['nombre'],
                    'tipo' => $vData['tipo'],
                ]);
                foreach ($vData['valores'] as $valueIndex => $valor) {
                    $varianteValor = VarianteValor::create([
                        'variante_id' => $variante->id,
                        'valor' => $valor,
                    ]);
                    $inlineValueIds["inline:{$variantIndex}:{$valueIndex}"] = $varianteValor->id;
                }
                $varianteIds[] = $variante->id;
            }

            // Link variant types to product
            foreach ($varianteIds as $vid) {
                ProductoVariante::create([
                    'owner_id' => $ownerId,
                    'producto_id' => $producto->id,
                    'variante_id' => $vid,
                ]);
            }

            // Create SKUs
            foreach ($validated['skus'] ?? [] as $skuIndex => $skuData) {
                $skuImage = $request->file("skus.{$skuIndex}.imagen");
                $retainedImage = isset($skuData['id'])
                    ? ($existingSkuImages[$skuData['id']] ?? null)
                    : null;
                $imagePath = $skuImage?->store('productos/variantes', 'public') ?? $retainedImage;

                if ($imagePath) {
                    $usedSkuImages[] = $imagePath;
                }

                $sku = SkuVariante::create([
                    'producto_id' => $producto->id,
                    'sku' => $skuData['sku'],
                    'imagen' => $imagePath,
                    'precio_venta' => $skuData['precio_venta'] ?? null,
                    'precio_compra' => $skuData['precio_compra'] ?? null,
                    'stock' => $skuData['stock'] ?? 0,
                    'stock_minimo' => $skuData['stock_minimo'] ?? 0,
                ]);

                foreach ($skuData['variante_valores'] as $vvId) {
                    SkuVarianteValor::create([
                        'sku_variante_id' => $sku->id,
                        'variante_valor_id' => $inlineValueIds[$vvId] ?? (int) $vvId,
                    ]);
                }
            }

            foreach (array_diff(array_unique(array_values($existingSkuImages)), array_unique($usedSkuImages)) as $unusedImage) {
                Storage::disk('public')->delete($unusedImage);
            }
        } elseif ($request->boolean('tiene_variantes') && $request->filled('variantes_legacy')) {
            // Legacy System A (deprecated)
            $producto->update(['tiene_variantes' => true]);

            $existingVariantes = $producto->variantes()->get()->keyBy('talla');
            $newTallas = collect($request->variantes_legacy)->pluck('talla')->toArray();

            foreach ($existingVariantes as $talla => $variante) {
                if (! in_array($talla, $newTallas)) {
                    $variante->delete();
                }
            }

            foreach ($request->variantes_legacy as $varianteData) {
                $childData = array_merge($updateDataFiltered, [
                    'codigo' => $varianteData['codigo'] ?: ($producto->codigo ? $producto->codigo.'-'.strtoupper($varianteData['talla']) : null),
                    'nombre' => $producto->nombre.' - '.strtoupper($varianteData['talla']),
                    'talla' => $varianteData['talla'],
                    'tiene_variantes' => false,
                    'parent_id' => $producto->id,
                ]);

                if ($existingVariantes->has($varianteData['talla'])) {
                    $existingVariantes->get($varianteData['talla'])->update($childData);
                } else {
                    Producto::create(array_merge($childData, [
                        'owner_id' => Auth::user()->getOwnerId(),
                        'user_id' => Auth::id(),
                    ]));
                }
            }
        } else {
            // No variants — clean up if was previously with variants
            if ($producto->tiene_variantes) {
                $producto->skus()->each(function ($sku) {
                    $sku->valores()->delete();
                    if ($sku->imagen) {
                        Storage::disk('public')->delete($sku->imagen);
                    }
                    $sku->delete();
                });
                $producto->productoVariantes()->delete();
                $producto->variantes()->delete();
            }
            $producto->update(['tiene_variantes' => false]);

            if (array_key_exists('warehouse_ids', $validated) || array_key_exists('stock', $validated) || array_key_exists('stock_minimo', $validated)) {
                $warehouseIds = $validated['warehouse_ids'] ?? [];
                $stock = isset($validated['stock']) ? (float) $validated['stock'] : null;
                $stockMinimo = (float) ($validated['stock_minimo'] ?? $producto->stock_minimo);

                $this->syncWarehouseInventory($producto, $warehouseIds, $stock, $stockMinimo);
            }
        }

        if ($request->boolean('envase_retornable') && is_null($request->envase_producto_id)) {
            $producto->update(['envase_producto_id' => $producto->id]);
        }

    }

    public function destroy(Producto $producto): RedirectResponse
    {
        $this->eliminarProducto($producto);

        return to_route('productos.index')->with('success', 'Producto eliminado correctamente.');
    }

    public function eliminarProducto(Producto $producto): void
    {
        if ($producto->owner_id !== Auth::user()->getOwnerId()) {
            abort(403, 'No tienes permiso para eliminar este producto.');
        }

        $producto->delete();
    }
}
