@php
    $control = 'min-h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring';
    $button = 'inline-flex min-h-9 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50';
    $primary = 'inline-flex min-h-9 items-center justify-center rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50';
    $money = static fn ($amount) => \Illuminate\Support\Number::currency((float) $amount, in: 'CLP', locale: 'es_CL');
    $cantidad = static fn ($valor): string => rtrim(rtrim(number_format((float) $valor, 3, ',', '.'), '0'), ',');
    $tipos = \App\Livewire\Boms\Index::TIPOS;
    $filtrosExportacion = array_filter([
        'search' => $busqueda,
        'tipo' => $tipo,
        'activo' => $activo,
    ], static fn ($valor): bool => $valor !== null && $valor !== '');
@endphp

<div class="mx-auto max-w-screen-2xl space-y-5 px-4 py-5 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">Composiciones</h1>
            <p class="text-sm text-muted-foreground">Listas de materiales, recetas, kits y fórmulas con costo estimado.</p>
        </div>
        <div class="flex w-full flex-wrap gap-2 sm:w-auto">
            <x-data-tools-dropdown
                model-name="Composiciones"
                label="Herramientas"
                :export-csv-url="route('boms.export', $filtrosExportacion)"
                :export-excel-url="route('boms.exportExcel', $filtrosExportacion)"
                :can-export="(bool) auth()->user()?->can('mrp.boms.export')"
                :can-import="(bool) auth()->user()?->can('mrp.boms.import')"
                import-method="importar"
                import-property="archivo"
                :max-size-mb="12"
            />
            @can('mrp.boms.create')
                <button type="button" class="{{ $button }} w-full justify-center sm:w-auto" wire:click="abrirCanvas">🧩 Lienzo de materiales</button>
                <button type="button" class="{{ $primary }} w-full justify-center sm:w-auto" wire:click="nueva">Nueva composición</button>
            @endcan
        </div>
    </div>

    @if($mensaje)
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-700" role="status">{{ $mensaje }}</p>
    @endif

    @error('archivo')
        <p class="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">{{ $message }}</p>
    @enderror

    <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="listado-boms">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="listado-boms" class="text-lg font-semibold">Listado</h2>
                <p class="text-sm text-muted-foreground" aria-live="polite">{{ $boms->total() }} registros</p>
            </div>
            <div class="flex gap-2">
                <button type="button" class="{{ $vista === 'tabla' ? $primary : $button }}" wire:click="$set('vista', 'tabla')" aria-pressed="{{ $vista === 'tabla' ? 'true' : 'false' }}">Tabla</button>
                <button type="button" class="{{ $vista === 'tarjetas' ? $primary : $button }}" wire:click="$set('vista', 'tarjetas')" aria-pressed="{{ $vista === 'tarjetas' ? 'true' : 'false' }}">Tarjetas</button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="grid gap-1 text-sm">Buscar
                <input class="{{ $control }} w-full" type="search" placeholder="Nombre o producto final" wire:model.live.debounce.350ms="busqueda">
            </label>
            <label class="grid gap-1 text-sm">Tipo
                <select class="{{ $control }} w-full" wire:model.live="tipo">
                    <option value="">Todos los tipos</option>
                    @foreach($tipos as $clave => $config)
                        <option value="{{ $clave }}">{{ $config[0] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm">Estado
                <select class="{{ $control }} w-full" wire:model.live="activo">
                    <option value="">Todos</option>
                    <option value="1">Activos</option>
                    <option value="0">Inactivos</option>
                </select>
            </label>
            <label class="grid gap-1 text-sm">Margen (%) para precio sugerido
                <input class="{{ $control }} w-full" type="number" min="0" max="1000" wire:model.live="margen">
            </label>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" class="{{ $button }} text-xs" wire:click="limpiarFiltros">Limpiar filtros</button>
            @foreach($tipos as $clave => $config)
                <button type="button" wire:click="setTipo('{{ $clave }}')"
                        class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $tipo === $clave ? 'border-violet-300 bg-violet-50 text-violet-700' : 'border-border text-muted-foreground hover:bg-muted' }}">
                    {{ $config[1] }}
                </button>
            @endforeach
        </div>

        @if($boms->isEmpty())
            <p class="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">No hay composiciones que coincidan con estos filtros.</p>
        @elseif($vista === 'tabla')
            <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead class="border-b border-border bg-muted/50">
                        <tr>
                            @foreach(['nombre' => 'Nombre', 'tipo' => 'Tipo', 'producto_final' => 'Producto final', 'cantidad' => 'Cant.'] as $campo => $etiqueta)
                                <th scope="col" class="whitespace-nowrap px-3 py-2">
                                    <button type="button" wire:click="ordenar('{{ $campo }}')" class="hover:underline">
                                        {{ $etiqueta }} @if($orden === $campo) {{ $direccion === 'asc' ? '↑' : '↓' }} @endif
                                    </button>
                                </th>
                            @endforeach
                            <th scope="col" class="px-3 py-2">Costo materiales</th>
                            <th scope="col" class="px-3 py-2">Precio sugerido</th>
                            <th scope="col" class="px-3 py-2">Estado</th>
                            <th scope="col" class="px-3 py-2">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach($boms as $bom)
                            <tr wire:key="bom-{{ $bom->id }}">
                                <td class="px-3 py-3 font-medium">{{ $bom->nombre }}</td>
                                <td class="px-3 py-3"><span class="rounded-full bg-violet-50 px-2 py-1 text-xs font-semibold text-violet-700">{{ $tipos[$bom->tipo][0] ?? ucfirst((string) $bom->tipo) }}</span></td>
                                <td class="px-3 py-3">{{ $bom->producto_final ?: '—' }}</td>
                                <td class="px-3 py-3 tabular-nums">{{ $cantidad($bom->cantidad) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums">{{ $money($this->costoMateriales($bom)) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-semibold text-emerald-700 tabular-nums">{{ $money($this->precioSugerido($bom)) }}</td>
                                <td class="px-3 py-3">
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $bom->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $bom->activo ? 'Activo' : 'Inactivo' }}</span>
                                </td>
                                <td class="px-3 py-3">@include('livewire.boms.acciones')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach($boms as $bom)
                    <article class="space-y-3 rounded-xl border border-border bg-background p-4" wire:key="tarjeta-{{ $bom->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="break-words font-semibold">{{ $bom->nombre }}</p>
                                <p class="text-xs text-muted-foreground">{{ $bom->producto_final ?: 'Sin producto final' }}</p>
                            </div>
                            <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $bom->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $bom->activo ? 'Activo' : 'Inactivo' }}</span>
                        </div>
                        <span class="inline-block rounded-full bg-violet-50 px-2 py-1 text-xs font-semibold text-violet-700">{{ $tipos[$bom->tipo][0] ?? ucfirst((string) $bom->tipo) }}</span>
                        <div class="flex justify-between text-sm">
                            <span class="text-muted-foreground">Costo: <strong class="text-foreground">{{ $money($this->costoMateriales($bom)) }}</strong></span>
                            <span class="font-semibold text-emerald-700">{{ $money($this->precioSugerido($bom)) }}</span>
                        </div>
                        @include('livewire.boms.acciones')
                    </article>
                @endforeach
            </div>
        @endif

        {{ $boms->links() }}
    </section>

    @if($formOpen)
        @include('livewire.boms.formulario')
    @endif

    @if($canvasOpen)
        @include('livewire.boms.canvas')
    @endif

    @if($detalle && $bomDetalle)
        @include('livewire.boms.detalle')
    @endif
</div>
