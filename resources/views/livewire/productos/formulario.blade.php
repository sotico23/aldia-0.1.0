@php
    $tituloModal = $editando ? 'Editar producto' : 'Nuevo producto';
    $etiquetaModal = $editando ? 'Modificación de ficha' : 'Alta de producto';
    $decimalesMoneda = \App\Enums\Currency::fromCountry(auth()->user()->country ?? 'CL')->decimals();
    $simboloMoneda = \App\Enums\Currency::fromCountry(auth()->user()->country ?? 'CL')->symbol();
    $stepPrecio = $decimalesMoneda === 0 ? '1' : '0.01';
    $esPesable = (bool) (($form['medida_pesable'] ?? false) || in_array($form['unidad_medida'] ?? 'unidad', ['kg', 'lt'], true));
    $stepCantidad = $esPesable ? 'any' : '1';
@endphp
<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/60 p-3 backdrop-blur-sm sm:items-center" x-data="skuCameraScanner" x-on:keydown.escape.window="handleEscape()">
    <section class="flex max-h-[92dvh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="producto-formulario-titulo" x-trap.noscroll="!hasBlockingOverlay()">
        <header class="relative shrink-0 overflow-hidden bg-gradient-to-r from-violet-700 via-purple-700 to-teal-700 px-4 py-5 text-white sm:px-6 sm:py-6">
            <span aria-hidden="true" class="pointer-events-none absolute -right-2 top-1/2 hidden -translate-y-1/2 select-none text-[130px] leading-none opacity-10 sm:block">📦</span>
            <button type="button" wire:click="cerrar" aria-label="Cerrar formulario" class="absolute right-4 top-4 rounded-full bg-white/15 p-1.5 text-white transition hover:bg-white/30">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
            </button>
            <span class="inline-flex rounded-full bg-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest">{{ $etiquetaModal }}</span>
            <h2 id="producto-formulario-titulo" class="mt-3 text-2xl font-black uppercase tracking-tight sm:text-3xl">{{ $tituloModal }}</h2>
            <p class="mt-1 text-sm text-white/80">Complete identificación, precios, inventario, variantes e imágenes.</p>
        </header>

        <form wire:submit="guardar" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6">
                @if($mensaje)
                    <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-700" role="status">{{ $mensaje }}</p>
                @endif

                <div class="rounded-xl border border-violet-200 bg-violet-50 p-4">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-violet-500">Identificación</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900">Código / SKU
                            <div class="flex items-center gap-2">
                                <input class="{{ $control }} min-w-0 flex-1" wire:model="form.codigo" maxlength="50" placeholder="Ej: PRO-0001">
                                <button type="button" class="{{ $button }} shrink-0" wire:click="buscarCodigo" wire:loading.attr="disabled" wire:target="buscarCodigo">Buscar</button>
                                <button type="button" class="{{ $button }} size-9 shrink-0 px-0" x-on:click="openScanner()" aria-label="Escanear SKU con la cámara" title="Escanear SKU con la cámara">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z" /><circle cx="12" cy="13" r="3" /></svg>
                                </button>
                            </div>
                            @error('form.codigo') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900">Nombre comercial *
                            <input class="{{ $control }}" wire:model="form.nombre" required maxlength="255">
                            @error('form.nombre') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900">Categoría
                            <select class="{{ $control }}" wire:model="form.categoria_id">
                                <option value="">Sin categoría</option>
                                @foreach($categorias as $categoria)
                                    <option value="{{ $categoria->id }}">{{ $categoria->nombre }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900">Marca / fabricante
                            <input class="{{ $control }}" wire:model="form.marca" maxlength="120" placeholder="Ej: Marca del producto">
                            @error('form.marca') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900">Presentación
                            <input class="{{ $control }}" wire:model="form.presentacion" maxlength="160" placeholder="Ej: 500 ml, 1 kg, 12 unidades">
                            @error('form.presentacion') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-violet-900 sm:col-span-2 lg:col-span-3">Descripción
                            <textarea class="{{ $control }}" wire:model="form.descripcion" rows="2"></textarea>
                        </label>
                    </div>
                </div>

                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-emerald-600">Precios e inventario</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Precio de compra
                            <input class="{{ $control }}" type="number" min="0" step="{{ $stepPrecio }}" wire:model="form.precio_compra">
                            @error('form.precio_compra') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Precio de venta
                            <input class="{{ $control }}" type="number" min="0" step="{{ $stepPrecio }}" wire:model="form.precio_venta">
                            @error('form.precio_venta') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        @if($precioSugerido)
                            <div class="rounded-lg border border-emerald-200 bg-white p-3 text-xs text-emerald-900 sm:col-span-2 lg:col-span-3" role="note">
                                <p>
                                    Precio de venta sugerido orientativo:
                                    <strong>{{ $simboloMoneda }}{{ number_format((float) $precioSugerido['valor'], $decimalesMoneda, ',', '.') }}</strong>
                                    (rango {{ $simboloMoneda }}{{ number_format((float) $precioSugerido['min'], $decimalesMoneda, ',', '.') }} – {{ $simboloMoneda }}{{ number_format((float) $precioSugerido['max'], $decimalesMoneda, ',', '.') }},
                                    {{ $precioSugerido['muestras'] }} empresas, dato anonimizado).
                                </p>
                                <button type="button" class="{{ $button }} mt-2" wire:click="aplicarPrecioSugerido">Usar precio sugerido</button>
                            </div>
                        @endif
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Comisión por unidad
                            <input class="{{ $control }}" type="number" min="0" step="{{ $stepPrecio }}" wire:model="form.comision_cajero_por_unidad">
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Stock mínimo
                            <input class="{{ $control }}" type="number" min="0" step="{{ $stepCantidad }}" wire:model="form.stock_minimo">
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Stock inicial
                            <input class="{{ $control }}" type="number" min="0" step="{{ $stepCantidad }}" wire:model="form.stock" @disabled($form['tiene_variantes'] ?? false)>
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-emerald-900">Fecha de vencimiento
                            <input class="{{ $control }}" type="date" wire:model="form.fecha_vencimiento">
                        </label>
                    </div>
                    <div class="mt-4">
                        <p class="mb-2 text-xs font-semibold text-emerald-800">Almacenes</p>
                        <div class="flex flex-wrap gap-2">
                            @forelse($almacenes as $almacen)
                                <label class="flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-sm text-emerald-900">
                                    <input type="checkbox" value="{{ $almacen->id }}" wire:model="form.warehouse_ids"> {{ $almacen->nombre }}
                                </label>
                            @empty
                                <p class="text-sm text-emerald-700">No hay almacenes activos.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-teal-600">Unidad, medida y envase</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Unidad de medida
                            <select class="{{ $control }}" wire:model.live="form.unidad_medida">
                                <option value="unidad">Unidad</option>
                                <option value="kg">Kilogramo</option>
                                <option value="lt">Litro</option>
                            </select>
                        </label>
                        <label class="flex items-center gap-2 self-end text-sm text-teal-900">
                            <input type="checkbox" wire:model.live="form.medida_pesable"> Producto pesable / métrico
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Tipo de medida
                            <select class="{{ $control }}" wire:model="form.tipo_medida">
                                <option value="unidad">Unidad</option>
                                <option value="kilo">Kilo</option>
                                <option value="litro">Litro</option>
                            </select>
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Cantidad por medida
                            <input class="{{ $control }}" type="number" min="0" step="any" wire:model="form.cantidad_medida">
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Contenido por unidad
                            <input class="{{ $control }}" type="number" min="0" step="any" wire:model="form.contenido_por_unidad">
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Peso base
                            <input class="{{ $control }}" type="number" min="0" step="any" wire:model="form.peso_base">
                        </label>
                        <label class="flex items-center gap-2 text-sm text-teal-900">
                            <input type="checkbox" wire:model.live="form.envase_retornable"> Envase retornable
                        </label>
                        @if($form['envase_retornable'] ?? false)
                            <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Producto envase
                                <select class="{{ $control }}" wire:model="form.envase_producto_id">
                                    <option value="">Asignar automáticamente</option>
                                    <option value="self">El mismo producto</option>
                                    @foreach($productosEnvase as $envase)
                                        <option value="{{ $envase->id }}">{{ $envase->nombre }} · {{ $envase->codigo }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="grid grid-cols-1 gap-1 text-sm text-teal-900">Tipo de envase
                                <input class="{{ $control }}" wire:model="form.tipo_envase" maxlength="50">
                            </label>
                        @endif
                    </div>
                </div>

                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-sky-600">Envío</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="flex items-center gap-2 self-end text-sm text-sky-900">
                            <input type="checkbox" wire:model.live="form.envio_gratis">
                            Envío gratis
                        </label>
                        @if($form['envio_gratis'] ?? false)
                            <label class="grid grid-cols-1 gap-1 text-sm text-sky-900">Comuna con envío gratis
                                <input class="{{ $control }}" wire:model.live.blur="form.envio_gratis_comuna" maxlength="100" placeholder="Vacío para todas las comunas">
                                @error('form.envio_gratis_comuna') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                            </label>
                        @endif
                        @if(!($form['envio_gratis'] ?? false) || filled($form['envio_gratis_comuna'] ?? null))
                            <label class="grid grid-cols-1 gap-1 text-sm text-sky-900">
                                {{ ($form['envio_gratis'] ?? false) ? 'Tarifa para otras comunas (CLP)' : 'Tarifa de envío (CLP)' }}
                                <input class="{{ $control }}" type="number" min="0" max="99999999" step="1" wire:model="form.precio_envio">
                                @error('form.precio_envio') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                            </label>
                        @endif
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                        <input type="checkbox" wire:model.live="form.tiene_variantes"> Este producto tiene variantes
                    </label>

                    @if($form['tiene_variantes'] ?? false)
                        <div class="mt-4 space-y-4 border-t border-slate-100 pt-4">
                            <div>
                                <p class="mb-2 text-xs font-semibold text-slate-700">Variantes existentes</p>
                                <div class="flex flex-wrap gap-2">
                                    @forelse($variantesDisponibles as $variante)
                                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
                                            <input type="checkbox" value="{{ $variante->id }}" wire:model.live="form.variante_ids"> {{ $variante->nombre }}
                                            <span class="text-xs text-muted-foreground">({{ $variante->valores->pluck('valor')->join(', ') }})</span>
                                        </label>
                                    @empty
                                        <p class="text-sm text-muted-foreground">No hay variantes creadas.</p>
                                    @endforelse
                                </div>
                            </div>

                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold text-slate-700">Nuevas variantes</p>
                                    <button type="button" class="{{ $button }}" wire:click="agregarVariante">Agregar variante</button>
                                </div>
                                @foreach($form['variantes'] ?? [] as $i => $variante)
                                    <div class="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2 lg:grid-cols-[1fr_120px_2fr_auto]" wire:key="variante-{{ $i }}">
                                        <input class="{{ $control }}" wire:model="form.variantes.{{ $i }}.nombre" placeholder="Nombre (Ej: Color)">
                                        <select class="{{ $control }}" wire:model="form.variantes.{{ $i }}.tipo">
                                            <option value="texto">Texto</option>
                                            <option value="color">Color</option>
                                            <option value="numero">Número</option>
                                        </select>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach($variante['valores'] ?? [] as $j => $valor)
                                                <div class="flex items-center gap-1">
                                                    <input class="{{ $control }} w-28" wire:model="form.variantes.{{ $i }}.valores.{{ $j }}" placeholder="Valor">
                                                    <button type="button" class="text-xs text-destructive" wire:click="quitarValor({{ $i }}, {{ $j }})">×</button>
                                                </div>
                                            @endforeach
                                            <button type="button" class="{{ $button }}" wire:click="agregarValor({{ $i }})">+ Valor</button>
                                        </div>
                                        <button type="button" class="text-xs text-destructive" wire:click="quitarVariante({{ $i }})">Quitar</button>
                                    </div>
                                @endforeach
                            </div>

                            <div>
                                <div class="mb-2 flex items-center justify-between">
                                    <p class="text-xs font-semibold text-slate-700">Combinaciones SKU ({{ count($form['skus'] ?? []) }})</p>
                                    <button type="button" class="{{ $button }}" wire:click="regenerarSkus">Generar combinaciones</button>
                                </div>
                                @if(empty($form['skus']))
                                    <p class="text-sm text-muted-foreground">Selecciona variantes y genera las combinaciones.</p>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[720px] text-left text-xs">
                                            <thead class="border-b border-slate-200 text-slate-500"><tr><th class="p-2">SKU</th><th class="p-2">Variante</th><th class="p-2">Precio</th><th class="p-2">Compra</th><th class="p-2">Stock</th><th class="p-2">Mín.</th><th class="p-2">Almacén</th></tr></thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach($form['skus'] as $i => $sku)
                                                    <tr wire:key="sku-{{ $i }}">
                                                        <td class="p-1"><input class="{{ $control }} w-36" wire:model="form.skus.{{ $i }}.sku"></td>
                                                        <td class="p-2 text-slate-700">{{ $sku['etiqueta'] ?? '—' }}</td>
                                                        <td class="p-1"><input class="{{ $control }} w-24" type="number" min="0" step="{{ $stepPrecio }}" wire:model="form.skus.{{ $i }}.precio_venta"></td>
                                                        <td class="p-1"><input class="{{ $control }} w-24" type="number" min="0" step="{{ $stepPrecio }}" wire:model="form.skus.{{ $i }}.precio_compra"></td>
                                                        <td class="p-1"><input class="{{ $control }} w-20" type="number" min="0" step="{{ $stepCantidad }}" wire:model="form.skus.{{ $i }}.stock"></td>
                                                        <td class="p-1"><input class="{{ $control }} w-20" type="number" min="0" step="{{ $stepCantidad }}" wire:model="form.skus.{{ $i }}.stock_minimo"></td>
                                                        <td class="p-1">
                                                            <select class="{{ $control }} w-32" wire:model="form.skus.{{ $i }}.almacen_id">
                                                                <option value="">—</option>
                                                                @foreach($almacenes as $almacen)
                                                                    <option value="{{ $almacen->id }}">{{ $almacen->nombre }}</option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-amber-700">Imágenes, video y publicación</p>

                    <div class="rounded-lg border border-dashed border-amber-300 bg-white p-4">
                        <p class="text-sm font-semibold text-amber-900">Imágenes del producto</p>
                        <p class="mt-1 text-xs text-amber-700">Selecciona una o varias imágenes en una sola vez. Formatos permitidos: JPG, PNG, WEBP, GIF, AVIF o HEIC (máximo 5 en total, 5 MB cada una). La primera será la imagen principal.</p>

                        @if($editando && $imagenesGuardadas !== [])
                            @php
                                $etiquetasImagenes = ['imagen' => 'Principal', 'imagen2' => 'Imagen 2', 'imagen3' => 'Imagen 3', 'imagen4' => 'Imagen 4', 'imagen5' => 'Imagen 5'];
                            @endphp
                            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                @foreach($etiquetasImagenes as $key => $label)
                                    @if(! empty($imagenesGuardadas[$key]))
                                        <label class="flex flex-col gap-1 overflow-hidden rounded-lg border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900">
                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($imagenesGuardadas[$key]) }}" alt="{{ $label }}" class="h-20 w-full rounded object-cover">
                                            <span class="flex items-center gap-1.5">
                                                <input type="checkbox" value="{{ $imagenesGuardadas[$key] }}" wire:model="imagenesExistentes.{{ $key }}">
                                                Conservar {{ $label }}
                                            </span>
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                            <p class="mt-2 text-xs text-amber-700">Desmarca una imagen para eliminarla al guardar.</p>
                        @endif

                        <label class="mt-3 grid grid-cols-1 gap-1 text-sm text-amber-900">
                            {{ $editando ? 'Agregar imágenes' : 'Subir imágenes' }}
                            <input class="{{ $control }}" type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/heic,image/heif" wire:model="imagenes">
                        </label>
                        @error('form.imagenes') <span class="mt-1 block text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        <p wire:loading wire:target="imagenes" class="mt-1 text-xs text-amber-700">Subiendo imágenes…</p>

                        @if(count($imagenes) > 0)
                            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                @foreach($imagenes as $indice => $imagen)
                                    <div class="relative overflow-hidden rounded-lg border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900">
                                        @if($imagen && str_starts_with((string) $imagen->getMimeType(), 'image/'))
                                            <img src="{{ $imagen->temporaryUrl() }}" alt="Imagen nueva {{ $indice + 1 }}" class="h-20 w-full rounded object-cover">
                                        @endif
                                        <p class="mt-1 truncate" title="{{ $imagen?->getClientOriginalName() }}">{{ $imagen?->getClientOriginalName() }}</p>
                                        <button type="button" class="mt-1 text-xs font-semibold text-destructive" wire:click="quitarImagenNueva({{ $indice }})">Quitar</button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="mt-4 rounded-lg border border-amber-200 bg-white p-4">
                        <p class="text-sm font-semibold text-amber-900">Video del producto</p>
                        <p class="mb-2 mt-1 text-xs text-amber-700">Archivo separado de las imágenes: un solo video en formato MP4, WEBM u OGV (máximo 10 MB).</p>
                        <label class="grid grid-cols-1 gap-1 text-sm text-amber-900">Subir video
                            <input class="{{ $control }}" type="file" accept="video/mp4,video/webm,video/ogg" wire:model="video">
                        </label>
                        @error('form.video') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        @if($editando)
                            <p class="mt-1 text-xs text-amber-700">Si no seleccionas un video nuevo, se conserva el actual.</p>
                        @endif
                        <p wire:loading wire:target="video" class="mt-1 text-xs text-amber-700">Subiendo video…</p>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="grid grid-cols-1 gap-1 text-sm text-amber-900">Estado
                            <select class="{{ $control }}" wire:model="form.activo">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </label>
                        <label class="grid grid-cols-1 gap-1 text-sm text-amber-900">Marketplace
                            <select class="{{ $control }}" wire:model="form.mostrar_en_perfil">
                                <option value="1">Publicado en perfil</option>
                                <option value="0">Oculto</option>
                            </select>
                        </label>
                    </div>
                </div>

                @if($errors->any())
                    <ul class="list-inside list-disc rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive" role="alert">
                        @foreach(array_unique($errors->all()) as $mensajeError)
                            <li>{{ $mensajeError }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:px-6">
                <button type="button" class="{{ $button }} w-full justify-center bg-white sm:w-auto" wire:click="cerrar">Cerrar</button>
                <button type="submit" class="{{ $primary }} w-full justify-center sm:w-auto" wire:loading.attr="disabled" wire:target="guardar">
                    <span wire:loading.remove wire:target="guardar">Guardar producto</span>
                    <span wire:loading wire:target="guardar">Guardando…</span>
                </button>
            </footer>
        </form>
    </section>

    <div x-show="scannerOpen" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center bg-slate-950/70 p-3 backdrop-blur-sm sm:items-center" role="dialog" aria-modal="true" aria-labelledby="sku-camera-titulo" x-on:click.self="closeScanner()">
        <div class="flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl" x-trap.noscroll="scannerOpen">
            <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-6">
                <h2 id="sku-camera-titulo" class="flex items-center gap-2 text-base font-bold text-slate-900">
                    <svg class="h-5 w-5 text-violet-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z" /><circle cx="12" cy="13" r="3" /></svg>
                    Escanear SKU
                </h2>
                <button type="button" x-on:click="closeScanner()" aria-label="Cerrar cámara" class="rounded-full bg-slate-100 p-1.5 text-slate-600 transition hover:bg-slate-200">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
                </button>
            </header>
            <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4 sm:p-6">
                <div id="sku-camera-reader" class="min-h-56 w-full overflow-hidden rounded-xl bg-black sm:min-h-64 [&_video]:h-full [&_video]:w-full [&_video]:object-cover"></div>
                <div x-show="scannerError !== ''" role="alert" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" x-text="scannerError"></div>
                <p x-show="scannerError === ''" class="flex items-center justify-center gap-2 text-center text-sm text-muted-foreground" aria-live="polite">
                    <span x-show="scannerStarting">Iniciando cámara…</span>
                    <span x-show="!scannerStarting">Centra el código de barras o QR dentro del recuadro.</span>
                </p>
            </div>
            <footer class="flex shrink-0 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:justify-end sm:px-6">
                <button type="button" class="{{ $button }} w-full justify-center bg-white sm:w-auto" x-on:click="closeScanner()">Cerrar cámara</button>
            </footer>
        </div>
    </div>

    @if($skuDuplicado)
        @php
            $origenCatalogo = ($skuDuplicado['origen'] ?? 'empresa') === 'catalogo';
        @endphp
        <div class="fixed inset-0 z-[80] flex items-end justify-center bg-slate-950/70 p-3 backdrop-blur-sm sm:items-center" role="dialog" aria-modal="true" aria-labelledby="sku-duplicado-titulo">
            <div class="flex max-h-[92dvh] w-full max-w-md flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl" x-trap.noscroll="true">
                <header class="border-b px-4 py-4 sm:px-6 {{ $origenCatalogo ? 'border-teal-200 bg-teal-50' : 'border-amber-200 bg-amber-50' }}">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-widest {{ $origenCatalogo ? 'bg-teal-100 text-teal-700' : 'bg-amber-100 text-amber-700' }}">{{ $origenCatalogo ? 'Catálogo compartido' : 'Código registrado' }}</span>
                    <h2 id="sku-duplicado-titulo" class="mt-2 text-lg font-bold text-slate-900">{{ $origenCatalogo ? 'Producto de referencia' : 'SKU ya registrado' }}</h2>
                </header>
                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4 text-sm text-slate-700 sm:p-6">
                    @if($origenCatalogo)
                        <p>
                            El código <strong class="break-all font-bold text-slate-900">{{ $skuDuplicado['codigo'] }}</strong> ya existe en el catálogo de referencia de otras empresas. Puedes reutilizar solo sus datos maestros básicos y sanitizados.
                        </p>
                        <p>
                            Producto de referencia:
                            <strong class="break-words font-bold text-slate-900">"{{ $skuDuplicado['nombre'] }}"</strong>
                        </p>
                        @if(filled($skuDuplicado['marca'] ?? null))
                            <p>Marca / fabricante: <strong class="text-slate-900">{{ $skuDuplicado['marca'] }}</strong></p>
                        @endif
                        @if(filled($skuDuplicado['presentacion'] ?? null))
                            <p>Presentación: <strong class="text-slate-900">{{ $skuDuplicado['presentacion'] }}</strong></p>
                        @endif
                        @if(filled($skuDuplicado['categoria_sugerida'] ?? null))
                            <p>Categoría sugerida: <strong class="text-slate-900">{{ $skuDuplicado['categoria_sugerida'] }}</strong></p>
                        @endif
                        @if(filled($skuDuplicado['descripcion'] ?? null))
                            <p class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">Descripción de referencia: {{ $skuDuplicado['descripcion'] }}</p>
                        @endif
                        @if(filled($skuDuplicado['empresa'] ?? null))
                            <p class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-xs text-indigo-900">
                                Empresa de origen (visible solo para administradores): <strong>{{ $skuDuplicado['empresa'] }}</strong>
                            </p>
                        @endif
                        @if($precioSugerido)
                            <p class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900">
                                Precio de venta sugerido orientativo:
                                <strong>{{ $simboloMoneda }}{{ number_format((float) $precioSugerido['valor'], $decimalesMoneda, ',', '.') }}</strong>
                                (rango {{ $simboloMoneda }}{{ number_format((float) $precioSugerido['min'], $decimalesMoneda, ',', '.') }} – {{ $simboloMoneda }}{{ number_format((float) $precioSugerido['max'], $decimalesMoneda, ',', '.') }},
                                {{ $precioSugerido['muestras'] }} empresas). Es opcional y puedes editarlo antes de guardar.
                            </p>
                        @endif
                        <p class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                            No se copian precios de compra, costos, márgenes ni stock de otras empresas. Revisa los datos antes de guardar. Si es un medicamento o producto regulado, verifica su información y registro sanitario; el sistema no realiza validación clínica automática.
                        </p>
                        <p>¿Deseas autocompletar con estos datos maestros o ingresar los campos manualmente?</p>
                    @else
                        <p>
                            El código <strong class="break-all font-bold text-slate-900">{{ $skuDuplicado['codigo'] }}</strong> ya está registrado y pertenece al producto
                            <strong class="break-words font-bold text-slate-900">"{{ $skuDuplicado['nombre'] }}"</strong>.
                        </p>
                        <p>¿Deseas autocompletar el formulario con los datos existentes o ingresar los campos manualmente?</p>
                    @endif
                </div>
                <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:flex-row sm:justify-end sm:px-6">
                    <button type="button" class="{{ $button }} w-full justify-center bg-white sm:w-auto" wire:click="ingresarSkuManualmente" wire:loading.attr="disabled">Ingresar manualmente</button>
                    <button type="button" class="{{ $primary }} w-full justify-center sm:w-auto" wire:click="autocompletarSkuDuplicado" wire:loading.attr="disabled" wire:target="autocompletarSkuDuplicado">
                        <span wire:loading.remove wire:target="autocompletarSkuDuplicado">Autocompletar datos</span>
                        <span wire:loading wire:target="autocompletarSkuDuplicado">Cargando…</span>
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>
