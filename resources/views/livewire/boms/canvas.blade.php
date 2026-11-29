@php
    $materiales = $form['materiales'] ?? [];
    $costoTotal = collect($materiales)->sum(fn ($m) => (float) ($m['costo_total'] ?? 0));
    $precioSugerido = $costoTotal * (1 + $margen / 100);
    $tiposCanvas = \App\Livewire\Boms\Index::TIPOS;
    $configTipo = $tiposCanvas[$form['tipo'] ?? 'bom'] ?? $tiposCanvas['bom'];
    $circunferencia = 2 * 3.14159 * 42;
    $offset = 0;
@endphp

<div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-slate-950/70 p-3 backdrop-blur-sm sm:items-center" wire:keydown.escape.window="cerrarCanvas">
    <section class="flex max-h-[94dvh] w-full max-w-7xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="bom-canvas-titulo" x-trap.noscroll="true">
        <header class="relative shrink-0 overflow-hidden bg-gradient-to-r from-violet-700 via-purple-700 to-teal-700 px-4 py-5 text-white sm:px-6 sm:py-6">
            <span aria-hidden="true" class="pointer-events-none absolute -right-2 top-1/2 hidden -translate-y-1/2 select-none text-[130px] leading-none opacity-10 sm:block">🧩</span>
            <button type="button" wire:click="cerrarCanvas" aria-label="Cerrar lienzo" class="absolute right-4 top-4 rounded-full bg-white/15 p-1.5 text-white transition hover:bg-white/30">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
            </button>
            <span class="inline-flex rounded-full bg-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest">Lienzo de composición</span>
            <h2 id="bom-canvas-titulo" class="mt-3 text-2xl font-black uppercase tracking-tight sm:text-3xl">{{ $form['nombre'] ?: 'Nueva composición' }}</h2>
            <p class="mt-1 text-sm text-white/80">{{ $configTipo[0] }} · arrastra materiales al lienzo para construir el producto final.</p>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[240px_minmax(0,1fr)_260px]">
                {{-- Paleta de materiales --}}
                <aside class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-slate-500">Materiales disponibles</p>
                    <p class="mb-3 text-xs text-slate-500">Arrastra al lienzo</p>
                    <div class="max-h-[520px] space-y-2 overflow-y-auto pr-1">
                        @forelse($materialesDisponibles as $materialDisponible)
                            <div draggable="true"
                                 x-on:dragstart="$event.dataTransfer.setData('productoId', '{{ $materialDisponible->id }}'); $event.dataTransfer.effectAllowed = 'copy'"
                                 class="cursor-grab rounded-lg border border-slate-200 bg-white p-2.5 shadow-sm transition hover:border-violet-300 active:cursor-grabbing">
                                <p class="truncate text-xs font-semibold text-slate-800">{{ $materialDisponible->nombre }}</p>
                                <p class="mt-0.5 text-[10px] text-slate-500">{{ $materialDisponible->codigo ?: 'Sin código' }} · {{ $materialDisponible->unidad_medida }}</p>
                                <p class="mt-1 text-xs font-bold text-emerald-700">
                                    {{ number_format((float) ($materialDisponible->precio_compra ?: $materialDisponible->precio_venta), 0, ',', '.') }}
                                </p>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">No hay productos activos para usar como materiales.</p>
                        @endforelse
                    </div>
                </aside>

                {{-- Lienzo --}}
                <div class="rounded-xl border border-dashed border-violet-300 bg-violet-50/40">
                    <div class="flex items-center justify-between border-b border-violet-200 px-3 py-2">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-violet-600">Lienzo · {{ count($materiales) }} materiales</p>
                        <button type="button" class="text-xs font-semibold text-violet-700 hover:underline" wire:click="agregarMaterial">+ Material manual</button>
                    </div>
                    <div class="h-[520px] overflow-auto">
                        <div class="relative min-h-[520px] min-w-[640px]"
                             x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'copy'"
                             x-on:drop.prevent="const id = $event.dataTransfer.getData('productoId'); if (id) $wire.agregarMaterialProducto(Number(id))">

                            @foreach($materiales as $i => $material)
                                <div class="absolute w-60 rounded-xl border bg-white p-3 shadow-lg"
                                     style="left: {{ (int) ($material['x'] ?? 40) }}px; top: {{ (int) ($material['y'] ?? 40) }}px; border-color: {{ $this->colorMaterial($i) }}"
                                     wire:key="canvas-material-{{ $i }}">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="truncate text-xs font-bold text-slate-800">{{ $material['nombre'] ?: 'Material' }}</p>
                                            <p class="text-[10px] text-slate-500">{{ $this->colorMaterial($i) }}</p>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <span draggable="true"
                                                  x-on:dragstart="$event.dataTransfer.setData('materialIndex', '{{ $i }}'); $event.dataTransfer.effectAllowed = 'move'"
                                                  x-on:dragend="const r = $event.currentTarget.closest('.absolute').parentElement.getBoundingClientRect(); $wire.moverMaterial({{ $i }}, Math.max(0, Math.round($event.clientX - r.left)), Math.max(0, Math.round($event.clientY - r.top)))"
                                                  class="cursor-grab rounded-md bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600 active:cursor-grabbing" title="Arrastrar">⠿</span>
                                            <button type="button" class="text-xs text-destructive" wire:click="quitarMaterial({{ $i }})">×</button>
                                        </div>
                                    </div>
                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        <label class="grid gap-0.5 text-[10px] text-slate-500">Cantidad
                                            <input class="h-8 rounded-md border border-slate-200 px-2 text-xs" type="number" min="0" step="0.01"
                                                   wire:model.blur="form.materiales.{{ $i }}.cantidad" wire:change="actualizarMaterial({{ $i }})">
                                        </label>
                                        <label class="grid gap-0.5 text-[10px] text-slate-500">Medida
                                            <select class="h-8 rounded-md border border-slate-200 px-2 text-xs"
                                                    wire:change="cambiarUnidad({{ $i }}, $event.target.value)">
                                                @foreach(\App\Livewire\Boms\Index::UNIDADES as $unidad)
                                                    <option value="{{ $unidad }}" @selected(($material['unidad'] ?? 'unid') === $unidad)>{{ $unidad }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between text-xs">
                                        <span class="text-slate-500">Costo u. {{ number_format((float) ($material['costo_unitario'] ?? 0), 0, ',', '.') }}</span>
                                        <span class="font-black text-emerald-700">{{ number_format((float) ($material['costo_total'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                </div>
                            @endforeach

                            @if(empty($materiales))
                                <div class="flex h-full items-center justify-center px-6 text-center text-sm text-violet-500">
                                    Arrastra materiales desde la izquierda para empezar.
                                </div>
                            @endif

                            <div class="absolute bottom-4 right-4 w-64 rounded-xl bg-slate-900 p-3 text-white shadow-xl">
                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-300">{{ $configTipo[1] }}</p>
                                <p class="mt-1 truncate text-sm font-bold">{{ $form['producto_final'] ?: $form['nombre'] ?: 'Producto final' }}</p>
                                <div class="mt-2 flex justify-between text-xs"><span class="text-slate-300">Costo real</span><span>{{ number_format($costoTotal, 0, ',', '.') }}</span></div>
                                <div class="mt-1 flex justify-between text-xs font-bold"><span>Estimado ({{ $margen }}%)</span><span class="text-emerald-300">{{ number_format($precioSugerido, 0, ',', '.') }}</span></div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Gráficos y resumen --}}
                <aside class="space-y-4">
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">Distribución de costos</p>
                        <div class="flex items-center gap-4">
                            <svg viewBox="0 0 120 120" class="h-28 w-28 shrink-0" role="img" aria-label="Gráfico de costos por material">
                                <circle cx="60" cy="60" r="42" fill="none" stroke="#f1f5f9" stroke-width="16"></circle>
                                @foreach($materiales as $i => $material)
                                    @php
                                        $monto = (float) ($material['costo_total'] ?? 0);
                                        $porcentaje = $costoTotal > 0 ? $monto / $costoTotal : 0;
                                        $dash = $porcentaje * $circunferencia;
                                    @endphp
                                    @if($dash > 0)
                                        <circle cx="60" cy="60" r="42" fill="none" stroke="{{ $this->colorMaterial($i) }}" stroke-width="16"
                                                stroke-dasharray="{{ $dash }} {{ $circunferencia - $dash }}"
                                                stroke-dashoffset="{{ -$offset }}"
                                                transform="rotate(-90 60 60)"></circle>
                                        @php($offset += $dash)
                                    @endif
                                @endforeach
                                <text x="60" y="58" text-anchor="middle" class="fill-slate-800 text-xs font-bold">{{ count($materiales) }}</text>
                                <text x="60" y="72" text-anchor="middle" class="fill-slate-400 text-[9px]">materiales</text>
                            </svg>
                            <div class="min-w-0 flex-1 space-y-1">
                                @foreach($materiales as $i => $material)
                                    @php($porcentaje = $costoTotal > 0 ? ((float) ($material['costo_total'] ?? 0)) / $costoTotal * 100 : 0)
                                    <div class="flex items-center gap-1.5 text-[10px]">
                                        <span class="h-2 w-2 shrink-0 rounded-full" style="background: {{ $this->colorMaterial($i) }}"></span>
                                        <span class="truncate text-slate-600">{{ $material['nombre'] ?: 'Material' }}</span>
                                        <span class="ml-auto font-semibold text-slate-800">{{ number_format($porcentaje, 0) }}%</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">Costo por material</p>
                        <div class="space-y-2">
                            @foreach($materiales as $i => $material)
                                @php($porcentaje = $costoTotal > 0 ? ((float) ($material['costo_total'] ?? 0)) / $costoTotal * 100 : 0)
                                <div>
                                    <div class="flex justify-between text-[10px] text-slate-600">
                                        <span class="truncate">{{ $material['nombre'] ?: 'Material' }}</span>
                                        <span>{{ number_format((float) ($material['costo_total'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full" style="width: {{ max(2, $porcentaje) }}%; background: {{ $this->colorMaterial($i) }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <label class="grid gap-1 text-xs text-emerald-900">Margen de ganancia (%)
                            <input class="h-9 rounded-md border border-emerald-200 bg-white px-2 text-sm" type="number" min="0" max="1000" wire:model.live="margen">
                        </label>
                        <div class="mt-3 flex justify-between text-sm"><span class="text-emerald-700">Costo real</span><span class="font-bold text-emerald-900">{{ number_format($costoTotal, 0, ',', '.') }}</span></div>
                        <div class="mt-1 flex justify-between text-sm"><span class="text-emerald-700">Ganancia</span><span class="font-bold text-emerald-900">{{ number_format($precioSugerido - $costoTotal, 0, ',', '.') }}</span></div>
                        <div class="mt-2 flex justify-between border-t border-emerald-200 pt-2 text-base"><span class="font-bold text-emerald-800">Precio estimado</span><span class="font-black text-emerald-900">{{ number_format($precioSugerido, 0, ',', '.') }}</span></div>
                    </div>
                </aside>
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:px-6">
            <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted" wire:click="cerrarCanvas">Cerrar</button>
            <button type="button" class="inline-flex min-h-9 items-center justify-center rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                    wire:click="guardarDesdeCanvas" wire:loading.attr="disabled" wire:target="guardarDesdeCanvas">
                Guardar composición
            </button>
        </footer>
    </section>
</div>
