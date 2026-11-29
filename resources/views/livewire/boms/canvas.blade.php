@php
    $materiales = $form['materiales'] ?? [];
    $costoTotal = $this->costoTotalMateriales();
    $ganancia = $this->gananciaFinal();
    $porcentajeCosto = $this->porcentajeCosto();
    $porcentajeGanancia = $this->porcentajeGanancia();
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
            <p class="mt-1 text-sm text-white/80">{{ $configTipo[0] }} · agrega materiales, distribúyelos en el lienzo y construye el producto final.</p>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_280px]">
                {{-- Lienzo --}}
                <div class="rounded-xl border border-dashed border-violet-300 bg-violet-50/40">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-violet-200 px-3 py-2">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-violet-600">
                            Lienzo · {{ count($materiales) }} {{ count($materiales) === 1 ? 'material' : 'materiales' }}
                        </p>
                        <button type="button" class="rounded-md bg-violet-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-violet-700" wire:click="agregarMaterial">
                            + Agregar material
                        </button>
                    </div>
                    <div class="h-[520px] overflow-auto">
                        <div class="relative min-h-[520px] min-w-[640px]">
                            @foreach($materiales as $i => $material)
                                <div class="absolute w-72 rounded-xl border bg-white p-3 shadow-lg"
                                     style="left: {{ (int) ($material['x'] ?? 40) }}px; top: {{ (int) ($material['y'] ?? 40) }}px; border-color: {{ $this->colorMaterial($i) }}"
                                     wire:key="canvas-material-{{ $i }}">
                                    <div class="flex items-start justify-between gap-2">
                                        <label class="min-w-0 flex-1 grid gap-0.5 text-[10px] text-slate-500">Nombre del material
                                            <input class="h-8 w-full rounded-md border border-slate-200 px-2 text-xs font-semibold text-slate-800"
                                                   wire:model.blur="form.materiales.{{ $i }}.nombre" placeholder="Ej: Harina" required>
                                        </label>
                                        <div class="flex items-center gap-1 pt-4">
                                            <span draggable="true"
                                                  x-on:dragstart="$event.dataTransfer.effectAllowed = 'move'"
                                                  x-on:dragend="const r = $event.currentTarget.closest('.absolute').parentElement.getBoundingClientRect(); $wire.moverMaterial({{ $i }}, Math.max(0, Math.round($event.clientX - r.left)), Math.max(0, Math.round($event.clientY - r.top)))"
                                                  class="cursor-grab rounded-md bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600 active:cursor-grabbing" title="Arrastrar">⠿</span>
                                            <button type="button" class="text-xs text-destructive" wire:click="quitarMaterial({{ $i }})">×</button>
                                        </div>
                                    </div>

                                    <div class="mt-2 rounded-md bg-slate-50 p-2">
                                        <p class="mb-1 text-[9px] font-bold uppercase tracking-wider text-slate-500">Presentación base (compra)</p>
                                        <div class="grid grid-cols-[0.7fr_1fr_1fr] gap-1">
                                            <input class="h-8 rounded-md border border-slate-200 px-1.5 text-xs" type="number" min="0" step="0.01"
                                                   wire:model.blur="form.materiales.{{ $i }}.base_cantidad" wire:change="cambiarBase({{ $i }})" aria-label="Cantidad base">
                                            <select class="h-8 rounded-md border border-slate-200 px-1 text-xs"
                                                    wire:change="cambiarBase({{ $i }})" wire:model="form.materiales.{{ $i }}.base_unidad" aria-label="Unidad base">
                                                @foreach(\App\Livewire\Boms\Index::UNIDADES as $unidad)
                                                    <option value="{{ $unidad }}" @selected(($material['base_unidad'] ?? 'kg') === $unidad)>{{ $unidad }}</option>
                                                @endforeach
                                            </select>
                                            <input class="h-8 rounded-md border border-slate-200 px-1.5 text-xs" type="number" min="0" step="0.01"
                                                   wire:model.blur="form.materiales.{{ $i }}.base_costo" wire:change="cambiarBase({{ $i }})" aria-label="Costo de la presentación">
                                        </div>
                                    </div>

                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        <label class="grid gap-0.5 text-[10px] text-slate-500">Cantidad usada
                                            <input class="h-8 rounded-md border border-slate-200 px-2 text-xs" type="number" min="0" step="0.01"
                                                   wire:model.blur="form.materiales.{{ $i }}.cantidad" wire:change="actualizarMaterial({{ $i }})">
                                        </label>
                                        <label class="grid gap-0.5 text-[10px] text-slate-500">Medida usada
                                            <select class="h-8 rounded-md border border-slate-200 px-2 text-xs"
                                                    wire:change="cambiarUnidad({{ $i }}, $event.target.value)">
                                                @foreach(\App\Livewire\Boms\Index::UNIDADES as $unidad)
                                                    <option value="{{ $unidad }}" @selected(($material['unidad'] ?? 'kg') === $unidad)>{{ $unidad }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between rounded-md bg-emerald-50 px-2 py-1.5 text-xs">
                                        <span class="text-emerald-800">Costo usado</span>
                                        <span class="font-black text-emerald-700">{{ number_format($this->costoMaterial($i), 0, ',', '.') }}</span>
                                    </div>
                                    <p class="mt-1 text-[9px] text-slate-400">
                                        {{ number_format((float) ($material['base_cantidad'] ?? 1), 0, ',', '.') }} {{ $material['base_unidad'] ?? 'kg' }} =
                                        {{ number_format((float) ($material['base_costo'] ?? 0), 0, ',', '.') }} ·
                                        {{ number_format((float) ($material['cantidad'] ?? 0), 0, ',', '.') }} {{ $material['unidad'] ?? 'kg' }} usados
                                    </p>
                                </div>
                            @endforeach

                            @if(empty($materiales))
                                <div class="flex h-full flex-col items-center justify-center gap-3 px-6 text-center">
                                    <p class="text-sm text-violet-600">Aún no hay materiales en el lienzo.</p>
                                    <button type="button" class="rounded-md bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700" wire:click="agregarMaterial">
                                        + Agregar primer material
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Producto final, gráficos y resumen --}}
                <aside class="space-y-4">
                    <div class="rounded-xl bg-slate-900 p-4 text-white shadow-lg">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-300">{{ $configTipo[1] }}</p>
                        <p class="mt-1 text-base font-bold">{{ $form['producto_final'] ?: ($form['nombre'] ?: 'Producto final') }}</p>
                        <p class="mt-0.5 text-xs text-slate-400">Cantidad a producir: {{ $form['cantidad'] ?? 1 }}</p>
                        <div class="mt-3 space-y-1 border-t border-slate-700 pt-3 text-xs">
                            <div class="flex justify-between"><span class="text-slate-300">Costo de materiales</span><span class="font-semibold">{{ number_format($costoTotal, 0, ',', '.') }}</span></div>
                            <div class="flex justify-between"><span class="text-slate-300">% gastado en materiales</span><span class="font-semibold text-amber-300">{{ number_format($porcentajeCosto, 1, ',', '.') }}%</span></div>
                            <div class="flex justify-between"><span class="text-slate-300">Ganancia</span><span class="font-semibold text-emerald-300">{{ number_format($ganancia, 0, ',', '.') }} ({{ number_format($porcentajeGanancia, 1, ',', '.') }}%)</span></div>
                            <div class="flex justify-between border-t border-slate-700 pt-2 text-sm"><span class="font-bold">Precio final</span><span class="font-black text-emerald-300">{{ number_format($precioFinal, 0, ',', '.') }}</span></div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">Distribución de costos</p>
                        <div class="flex items-center gap-4">
                            <svg viewBox="0 0 120 120" class="h-28 w-28 shrink-0" role="img" aria-label="Gráfico de costos por material">
                                <circle cx="60" cy="60" r="42" fill="none" stroke="#f1f5f9" stroke-width="16"></circle>
                                @foreach($materiales as $i => $material)
                                    @php
                                        $monto = $this->costoMaterial($i);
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
                                    @php($porcentaje = $costoTotal > 0 ? $this->costoMaterial($i) / $costoTotal * 100 : 0)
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
                                @php($porcentaje = $costoTotal > 0 ? $this->costoMaterial($i) / $costoTotal * 100 : 0)
                                <div>
                                    <div class="flex justify-between text-[10px] text-slate-600">
                                        <span class="truncate">{{ $material['nombre'] ?: 'Material' }}</span>
                                        <span>{{ number_format($this->costoMaterial($i), 0, ',', '.') }}</span>
                                    </div>
                                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full" style="width: {{ max(2, $porcentaje) }}%; background: {{ $this->colorMaterial($i) }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <label class="grid gap-1 text-xs text-emerald-900">Precio de venta del producto final
                            <input class="h-9 rounded-md border border-emerald-200 bg-white px-2 text-sm font-bold" type="number" min="0" step="0.01" wire:model.live="precioFinal" placeholder="Ej: 3500">
                        </label>
                        <div class="mt-3 space-y-1 border-t border-emerald-200 pt-3 text-xs">
                            <div class="flex justify-between"><span class="text-emerald-700">Costo de materiales usados</span><span class="font-bold text-emerald-900">{{ number_format($costoTotal, 0, ',', '.') }}</span></div>
                            <div class="flex justify-between"><span class="text-emerald-700">% del precio gastado</span><span class="font-bold text-amber-700">{{ number_format($porcentajeCosto, 1, ',', '.') }}%</span></div>
                            <div class="flex justify-between"><span class="text-emerald-700">% de ganancia</span><span class="font-bold text-emerald-900">{{ number_format($porcentajeGanancia, 1, ',', '.') }}%</span></div>
                        </div>
                        <p class="mt-2 text-[11px] text-emerald-700">El porcentaje se recalcula al cambiar materiales o el precio final.</p>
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
