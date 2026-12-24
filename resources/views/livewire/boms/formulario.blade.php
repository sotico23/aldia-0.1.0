@php
    $tipos = \App\Livewire\Boms\Index::TIPOS;
    $unidades = \App\Livewire\Boms\Index::UNIDADES;
    $tipoActual = $form['tipo'] ?? 'bom';
    $configTipo = $tipos[$tipoActual] ?? $tipos['bom'];
    $costoTotal = collect($form['materiales'] ?? [])
        ->sum(fn ($material) => (float) ($material['cantidad'] ?? 0) * (float) ($material['costo_unitario'] ?? 0));
    $tituloModal = $editando ? 'Editar composición' : 'Nueva composición';
    $etiquetaModal = $editando ? 'Edición de composición' : 'Alta de composición';
    $decimalesMoneda = \App\Enums\Currency::fromCountry(auth()->user()->country ?? 'CL')->decimals();
    $stepPrecio = $decimalesMoneda === 0 ? '1' : '0.01';
    $unidadesDiscretas = ['unid', 'pieza', 'porción', 'paq', 'docena', 'caja'];
@endphp
<div class="fixed inset-0 z-50 flex items-start justify-center overflow-hidden bg-slate-950/60 p-2 backdrop-blur-sm sm:items-center sm:p-3" wire:keydown.escape.window="cerrar">
    <section class="flex max-h-[calc(100dvh-1rem)] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl sm:max-h-[92dvh]" role="dialog" aria-modal="true" aria-labelledby="bom-formulario-titulo" x-trap.noscroll="true">
        <header class="relative shrink-0 overflow-hidden bg-gradient-to-r from-violet-700 via-purple-700 to-teal-700 px-4 py-[clamp(0.75rem,3vh,1.5rem)] pr-12 text-white sm:px-6">
            <span aria-hidden="true" class="pointer-events-none absolute -right-2 top-1/2 hidden -translate-y-1/2 select-none text-[130px] leading-none opacity-10 sm:block">🧾</span>
            <button type="button" wire:click="cerrar" aria-label="Cerrar formulario" class="absolute right-4 top-4 rounded-full bg-white/15 p-1.5 text-white transition hover:bg-white/30">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
            </button>
            <span class="inline-flex rounded-full bg-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest">{{ $etiquetaModal }}</span>
            <h2 id="bom-formulario-titulo" class="mt-2 break-words pr-8 text-xl font-black uppercase tracking-tight sm:text-2xl lg:text-3xl">{{ $tituloModal }}</h2>
            <p class="mt-1 text-sm text-white/80">{{ $configTipo[0] }} · {{ $configTipo[1] }} y {{ strtolower($configTipo[2]) }}s.</p>
        </header>

        <form wire:submit="guardar" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-4 py-3 sm:px-6 sm:py-5">
                <div class="grid grid-cols-1 gap-3 rounded-xl border border-violet-200 bg-violet-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="grid gap-1 text-sm text-violet-900">Nombre *
                        <input class="{{ $control }}" wire:model="form.nombre" required maxlength="255" placeholder="Ej: BOM bicicleta urbana">
                        @error('form.nombre') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                    </label>
                    <label class="grid gap-1 text-sm text-violet-900">Tipo
                        <select class="{{ $control }}" wire:model.live="form.tipo">
                            @foreach($tipos as $clave => $config)
                                <option value="{{ $clave }}">{{ $config[0] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm text-violet-900">{{ $configTipo[1] }}
                        <input class="{{ $control }}" wire:model="form.producto_final" maxlength="255" placeholder="Nombre del producto final">
                    </label>
                    <label class="grid gap-1 text-sm text-violet-900">Cantidad a producir
                        <input class="{{ $control }}" type="number" min="1" wire:model="form.cantidad">
                        @error('form.cantidad') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                    </label>
                    <label class="flex items-center gap-2 self-end text-sm text-violet-900">
                        <input type="checkbox" wire:model="form.activo"> Composición activa
                    </label>
                </div>

                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-widest text-emerald-600">{{ \Illuminate\Support\Str::plural($configTipo[2]) }}</p>
                            <p class="text-xs text-emerald-700">{{ count($form['materiales'] ?? []) }} registrados</p>
                        </div>
                        <button type="button" class="{{ $button }} w-full justify-center sm:w-auto" wire:click="agregarMaterial">+ Agregar {{ strtolower($configTipo[2]) }}</button>
                    </div>

                    @if(empty($form['materiales']))
                        <p class="rounded-lg border border-dashed border-emerald-300 p-6 text-center text-sm text-emerald-700">
                            Agrega los materiales necesarios para esta composición.
                        </p>
                    @else
                        <div class="space-y-2">
                            @foreach($form['materiales'] as $i => $material)
                                @php
                                    $esUnidadDiscreta = in_array($material['unidad'] ?? 'unid', $unidadesDiscretas, true);
                                @endphp
                                <div class="grid grid-cols-1 gap-2 rounded-lg border border-emerald-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-[2fr_0.7fr_0.9fr_1fr_1fr_auto]" wire:key="material-{{ $i }}">
                                    <input type="hidden" wire:model="form.materiales.{{ $i }}.base_cantidad">
                                    <input type="hidden" wire:model="form.materiales.{{ $i }}.base_unidad">
                                    <input type="hidden" wire:model="form.materiales.{{ $i }}.base_costo">
                                    <input type="hidden" wire:model="form.materiales.{{ $i }}.x">
                                    <input type="hidden" wire:model="form.materiales.{{ $i }}.y">
                                    <label class="grid gap-1 text-xs text-emerald-900">Nombre
                                        <input class="{{ $control }}" wire:model.blur="form.materiales.{{ $i }}.nombre" placeholder="Nombre del material">
                                        @error('form.materiales.'.$i.'.nombre') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="grid gap-1 text-xs text-emerald-900">Cantidad
                                        <input class="{{ $control }}" type="number" min="0" step="{{ $esUnidadDiscreta ? '1' : 'any' }}" wire:model.blur="form.materiales.{{ $i }}.cantidad" wire:change="actualizarMaterial({{ $i }})">
                                    </label>
                                    <label class="grid gap-1 text-xs text-emerald-900">Unidad
                                        <select class="{{ $control }}" wire:model.live="form.materiales.{{ $i }}.unidad">
                                            @foreach($unidades as $unidad)
                                                <option value="{{ $unidad }}">{{ $unidad }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-xs text-emerald-900">Costo unitario
                                        <input class="{{ $control }}" type="number" min="0" step="{{ $stepPrecio }}" wire:model.blur="form.materiales.{{ $i }}.costo_unitario" wire:change="actualizarMaterial({{ $i }})">
                                    </label>
                                    <label class="grid gap-1 text-xs text-emerald-900">Costo total
                                        <input class="{{ $control }} bg-muted" type="number" readonly wire:model="form.materiales.{{ $i }}.costo_total">
                                    </label>
                                    <button type="button" class="self-end text-xs text-destructive" wire:click="quitarMaterial({{ $i }})">Quitar</button>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-4 grid grid-cols-1 gap-3 border-t border-emerald-200 pt-4 sm:grid-cols-3">
                        <div class="rounded-lg bg-white p-3">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-emerald-600">Total {{ strtolower($configTipo[2]) }}es</p>
                            <p class="mt-1 text-lg font-black text-emerald-900">{{ number_format($costoTotal, 0, ',', '.') }}</p>
                        </div>
                        <label class="grid gap-1 text-xs text-emerald-900">Margen (%)
                            <input class="{{ $control }}" type="number" min="0" max="1000" wire:model.live="margen">
                        </label>
                        <div class="rounded-lg bg-white p-3">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-emerald-600">Precio sugerido</p>
                            <p class="mt-1 text-lg font-black text-emerald-700">{{ number_format($costoTotal * (1 + (float) $margen / 100), 0, ',', '.') }}</p>
                        </div>
                    </div>
                </div>

                <label class="block space-y-1 rounded-xl border border-slate-200 bg-white p-4 text-sm">Notas
                    <textarea class="{{ $control }}" wire:model="form.notas" rows="2" placeholder="Observaciones de la composición"></textarea>
                </label>

                @if($errors->any())
                    <ul class="list-inside list-disc rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive" role="alert">
                        @foreach(collect($errors->all())->flatten()->filter()->unique() as $mensajeError)
                            <li>{{ $mensajeError }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end sm:px-6 sm:py-4">
                <button type="button" class="{{ $button }} w-full justify-center bg-white sm:w-auto" wire:click="cerrar">Cerrar</button>
                <button type="submit" class="{{ $primary }} w-full justify-center sm:w-auto" wire:loading.attr="disabled" wire:target="guardar">
                    <span wire:loading.remove wire:target="guardar">Guardar composición</span>
                    <span wire:loading wire:target="guardar">Guardando…</span>
                </button>
            </footer>
        </form>
    </section>
</div>
