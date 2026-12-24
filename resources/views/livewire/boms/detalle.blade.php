@php
    $bom = $bomDetalle;
    $tipos = \App\Livewire\Boms\Index::TIPOS;
    $configTipo = $tipos[$bom->tipo] ?? $tipos['bom'];
    $materiales = $bom->materiales ?? [];
    $formatearCantidad = static fn ($valor): string => rtrim(rtrim(number_format((float) $valor, 3, ',', '.'), '0'), ',');
@endphp
<div class="fixed inset-0 z-50 flex items-start justify-center overflow-hidden bg-slate-950/60 p-2 backdrop-blur-sm sm:items-center sm:p-3" wire:keydown.escape.window="cerrarDetalle">
    <section class="flex max-h-[calc(100dvh-1rem)] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl sm:max-h-[92dvh]" role="dialog" aria-modal="true" aria-labelledby="bom-detalle-titulo" x-trap.noscroll="true">
        <header class="relative shrink-0 overflow-hidden bg-gradient-to-r from-violet-700 via-purple-700 to-teal-700 px-4 py-[clamp(0.75rem,3vh,1.5rem)] pr-12 text-white sm:px-6">
            <span aria-hidden="true" class="pointer-events-none absolute -right-2 top-1/2 hidden -translate-y-1/2 select-none text-[130px] leading-none opacity-10 sm:block">🧾</span>
            <button type="button" wire:click="cerrarDetalle" aria-label="Cerrar detalle" class="absolute right-4 top-4 rounded-full bg-white/15 p-1.5 text-white transition hover:bg-white/30">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
            </button>
            <span class="inline-flex rounded-full bg-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest">Detalle de composición</span>
            <h2 id="bom-detalle-titulo" class="mt-2 break-words pr-8 text-xl font-black uppercase tracking-tight sm:text-2xl lg:text-3xl">{{ $bom->nombre }}</h2>
            <p class="mt-1 text-sm text-white/80">{{ $configTipo[0] }} · {{ $bom->producto_final ?: 'Sin producto final' }}</p>
        </header>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-4 py-3 sm:px-6 sm:py-5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-violet-200 bg-violet-50 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-violet-500">Cantidad</p>
                    <p class="mt-2 text-2xl font-black text-violet-900">{{ $formatearCantidad($bom->cantidad) }}</p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-emerald-600">Costo materiales</p>
                    <p class="mt-2 text-2xl font-black text-emerald-800">{{ number_format($this->costoMateriales($bom), 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-teal-600">Precio sugerido ({{ $margen }}%)</p>
                    <p class="mt-2 text-2xl font-black text-teal-800">{{ number_format($this->precioSugerido($bom), 0, ',', '.') }}</p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ \Illuminate\Support\Str::plural($configTipo[2]) }}</p>
                @if(empty($materiales))
                    <p class="text-sm text-muted-foreground">Esta composición no tiene materiales registrados.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[620px] text-left text-sm">
                            <thead class="border-b border-slate-200 text-[10px] uppercase tracking-wider text-slate-500">
                                <tr><th class="p-2">Material</th><th class="p-2">Presentación base</th><th class="p-2">Usado</th><th class="p-2 text-right">Costo usado</th><th class="p-2 text-right">Subtotal</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($materiales as $material)
                                    <tr>
                                        <td class="p-2 font-medium text-slate-800">{{ $material['nombre'] ?? '—' }}</td>
                                        <td class="p-2 text-slate-600">
                                            {{ number_format((float) ($material['base_cantidad'] ?? 1), 0, ',', '.') }} {{ $material['base_unidad'] ?? 'kg' }} =
                                            {{ number_format((float) ($material['base_costo'] ?? 0), 0, ',', '.') }}
                                        </td>
                                        <td class="p-2 tabular-nums">{{ number_format((float) ($material['cantidad'] ?? 0), 0, ',', '.') }} {{ $material['unidad'] ?? 'kg' }}</td>
                                        <td class="p-2 text-right tabular-nums">{{ number_format((float) ($material['costo_unitario'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="p-2 text-right font-semibold tabular-nums">{{ number_format((float) ($material['costo_total'] ?? 0), 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if($bom->notas)
                <div class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <span class="text-lg text-amber-500" aria-hidden="true">✅</span>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-amber-700">Notas</p>
                        <p class="mt-1 whitespace-pre-wrap text-sm text-amber-900">{{ $bom->notas }}</p>
                    </div>
                </div>
            @endif
        </div>

        <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-6 sm:py-4">
            <div class="w-full sm:w-auto">
                @can('mrp.boms.edit')
                    <button type="button" class="{{ $primary }} w-full justify-center sm:w-auto" wire:click="editar({{ $bom->id }})">Editar composición</button>
                @endcan
            </div>
            <button type="button" class="{{ $button }} w-full justify-center bg-white sm:w-auto" wire:click="cerrarDetalle">Cerrar detalle</button>
        </footer>
    </section>
</div>
