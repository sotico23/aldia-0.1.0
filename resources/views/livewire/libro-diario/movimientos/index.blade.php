@php
    $control = 'min-h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring';
    $button = 'inline-flex min-h-11 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50';
    $primary = 'inline-flex min-h-11 items-center justify-center rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50';
    $money = static fn ($amount): string => \Illuminate\Support\Number::currency((float) ($amount ?? 0), in: 'CLP', locale: 'es_CL');
    $tipoLabels = collect($tipos)->pluck('label', 'value');
    $tipoColores = [
        'ingreso' => 'bg-emerald-50 text-emerald-700',
        'egreso' => 'bg-rose-50 text-rose-700',
        'gasto' => 'bg-amber-50 text-amber-700',
        'pago' => 'bg-sky-50 text-sky-700',
    ];
    $estadoColores = [
        'confirmado' => 'bg-emerald-50 text-emerald-700',
        'pendiente' => 'bg-amber-50 text-amber-700',
        'anulado' => 'bg-slate-100 text-slate-600',
    ];
    $tiposFormulario = \App\Enums\LibroDiario\TipoMovimiento::cases();
@endphp

<div class="mx-auto max-w-screen-2xl space-y-5 px-4 py-5 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-primary">Libro Diario</p>
            <h1 class="text-2xl font-bold">Movimientos</h1>
            <p class="text-sm text-muted-foreground">Ingresos, egresos, gastos y pagos en pesos chilenos.</p>
        </div>
        <div class="flex w-full flex-wrap gap-2 sm:w-auto">
            <x-data-tools-dropdown
                model-name="Movimientos"
                label="Exportar"
                :export-csv-url="route('libro-diario.movimientos.export', $filtrosExportacion)"
                :export-excel-url="route('libro-diario.movimientos.exportExcel', $filtrosExportacion)"
                :can-export="(bool) auth()->user()?->can('libro-diario.movimientos.export')"
                :can-import="false"
            />
            @can('libro-diario.movimientos.create')
                <button type="button" class="{{ $primary }} w-full justify-center sm:w-auto" wire:click="nuevo">Nuevo movimiento</button>
            @endcan
        </div>
    </div>

    @if ($mensaje)
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-700" role="status">{{ $mensaje }}</p>
    @endif

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6" aria-label="Resumen de movimientos confirmados">
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Ingresos</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-emerald-700">{{ $money($resumen['ingresos']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Egresos</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-rose-700">{{ $money($resumen['egresos']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Gastos</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-amber-700">{{ $money($resumen['gastos']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Pagos</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-sky-700">{{ $money($resumen['pagos']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Salidas totales</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-rose-700">{{ $money($resumen['salidas_totales']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Saldo neto</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums {{ $resumen['saldo_neto'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($resumen['saldo_neto']) }}</p>
        </article>
    </section>
    <p class="-mt-2 text-xs text-muted-foreground">El resumen considera solo movimientos confirmados con los filtros actuales.</p>

    <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="listado-movimientos">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="listado-movimientos" class="text-lg font-semibold">Listado</h2>
                <p class="text-sm text-muted-foreground" aria-live="polite">{{ $movimientos->total() }} movimientos</p>
            </div>
            <span class="text-xs text-muted-foreground" wire:loading>Actualizando…</span>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <label class="grid gap-1 text-sm">Buscar
                <input class="{{ $control }}" type="search" placeholder="Categoría, referencia, nota o método" wire:model.live.debounce.350ms="busqueda">
            </label>
            <label class="grid gap-1 text-sm">Desde
                <input class="{{ $control }}" type="date" wire:model.live="desde">
            </label>
            <label class="grid gap-1 text-sm">Hasta
                <input class="{{ $control }}" type="date" wire:model.live="hasta">
            </label>
            <label class="grid gap-1 text-sm">Tipo
                <select class="{{ $control }}" wire:model.live="tipo">
                    <option value="">Todos los tipos</option>
                    @foreach ($tipos as $opcion)
                        <option value="{{ $opcion['value'] }}">{{ $opcion['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm">Estado
                <select class="{{ $control }}" wire:model.live="estado">
                    <option value="">Todos los estados</option>
                    @foreach ($estados as $opcion)
                        <option value="{{ $opcion['value'] }}">{{ $opcion['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm">Categoría
                <select class="{{ $control }}" wire:model.live="categoria">
                    <option value="">Todas las categorías</option>
                    @foreach ($categorias as $opcionCategoria)
                        <option value="{{ $opcionCategoria }}">{{ $opcionCategoria }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="{{ $button }} text-xs" wire:click="limpiarFiltros">Limpiar filtros</button>
        </div>

        @if ($movimientos->isEmpty())
            <div class="rounded-lg border border-dashed border-border p-8 text-center">
                <p class="text-sm text-muted-foreground">No hay movimientos que coincidan con estos filtros.</p>
                @can('libro-diario.movimientos.create')
                    <button type="button" class="{{ $primary }} mt-3" wire:click="nuevo">Registrar el primero</button>
                @endcan
            </div>
        @else
            <div class="grid grid-cols-1 gap-3 md:hidden">
                @foreach ($movimientos as $movimiento)
                    <article class="space-y-3 rounded-xl border border-border bg-background p-4" wire:key="movil-{{ $movimiento->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $tipoColores[$movimiento->tipo->value] ?? 'bg-muted text-foreground' }}">{{ $movimiento->tipo->label() }}</span>
                                <p class="mt-1 break-words font-semibold">{{ $movimiento->categoria }}</p>
                                <p class="text-xs text-muted-foreground">{{ $movimiento->fecha->format('d/m/Y') }}</p>
                            </div>
                            <p class="whitespace-nowrap text-lg font-bold tabular-nums {{ $movimiento->tipo->esIngreso() ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $movimiento->tipo->esIngreso() ? '+' : '-' }}{{ $money($movimiento->monto) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2 text-xs">
                            <span class="rounded-full px-2 py-1 font-semibold {{ $estadoColores[$movimiento->estado->value] ?? 'bg-muted text-foreground' }}">{{ $movimiento->estado->label() }}</span>
                            @if ($movimiento->metodo_pago)
                                <span class="rounded-full bg-muted px-2 py-1">{{ $movimiento->metodo_pago }}</span>
                            @endif
                            @if ($movimiento->aporte)
                                <span class="rounded-full bg-violet-50 px-2 py-1 font-semibold text-violet-700">Aporte a meta</span>
                            @endif
                        </div>
                        @if ($movimiento->referencia || $movimiento->nota)
                            <p class="break-words text-xs text-muted-foreground">
                                {{ $movimiento->referencia }}
                                @if ($movimiento->referencia && $movimiento->nota) · @endif
                                {{ $movimiento->nota }}
                            </p>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            @can('libro-diario.movimientos.edit')
                                <button type="button" class="{{ $button }} flex-1" wire:click="editar({{ $movimiento->id }})">Editar</button>
                            @endcan
                            @can('libro-diario.movimientos.delete')
                                <button type="button" class="{{ $button }} flex-1 text-destructive" wire:click="eliminar({{ $movimiento->id }})" wire:confirm="¿Eliminar este movimiento? Esta acción no se puede deshacer.">Eliminar</button>
                            @endcan
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead class="border-b border-border bg-muted/50">
                        <tr>
                            <th scope="col" class="px-3 py-2">Fecha</th>
                            <th scope="col" class="px-3 py-2">Tipo</th>
                            <th scope="col" class="px-3 py-2">Categoría</th>
                            <th scope="col" class="px-3 py-2 text-right">Monto</th>
                            <th scope="col" class="px-3 py-2">Método</th>
                            <th scope="col" class="px-3 py-2">Referencia</th>
                            <th scope="col" class="px-3 py-2">Estado</th>
                            <th scope="col" class="px-3 py-2">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($movimientos as $movimiento)
                            <tr wire:key="fila-{{ $movimiento->id }}">
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums">{{ $movimiento->fecha->format('d/m/Y') }}</td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $tipoColores[$movimiento->tipo->value] ?? 'bg-muted text-foreground' }}">{{ $movimiento->tipo->label() }}</span>
                                </td>
                                <td class="px-3 py-3">
                                    <p class="max-w-[14rem] break-words font-medium">{{ $movimiento->categoria }}</p>
                                    @if ($movimiento->nota)
                                        <p class="max-w-[16rem] truncate text-xs text-muted-foreground" title="{{ $movimiento->nota }}">{{ $movimiento->nota }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums {{ $movimiento->tipo->esIngreso() ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ $movimiento->tipo->esIngreso() ? '+' : '-' }}{{ $money($movimiento->monto) }}
                                </td>
                                <td class="px-3 py-3">{{ $movimiento->metodo_pago ?: '—' }}</td>
                                <td class="px-3 py-3">
                                    {{ $movimiento->referencia ?: '—' }}
                                    @if ($movimiento->aporte)
                                        <span class="ml-1 inline-flex rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-semibold text-violet-700">Aporte</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $estadoColores[$movimiento->estado->value] ?? 'bg-muted text-foreground' }}">{{ $movimiento->estado->label() }}</span>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        @can('libro-diario.movimientos.edit')
                                            <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs" wire:click="editar({{ $movimiento->id }})">Editar</button>
                                        @endcan
                                        @can('libro-diario.movimientos.delete')
                                            <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs text-destructive" wire:click="eliminar({{ $movimiento->id }})" wire:confirm="¿Eliminar este movimiento? Esta acción no se puede deshacer.">Eliminar</button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                {{ $movimientos->links() }}
            </div>
        @endif
    </section>

    @if ($formulario)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/60 p-2 backdrop-blur-sm sm:items-center sm:p-4" wire:keydown.escape.window="cerrar">
            <section class="w-full max-w-2xl rounded-2xl border border-border bg-card shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="movimiento-form-titulo" x-trap.noscroll="true">
                <header class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5">
                    <div>
                        <h2 id="movimiento-form-titulo" class="text-lg font-bold">{{ $editando ? 'Editar movimiento' : 'Nuevo movimiento' }}</h2>
                        <p class="text-xs text-muted-foreground">Los montos se ingresan en pesos chilenos (CLP), sin decimales.</p>
                    </div>
                    <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs" wire:click="cerrar" aria-label="Cerrar formulario">Cerrar</button>
                </header>

                <form wire:submit="guardar" class="space-y-4 p-4 sm:p-5">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm">Tipo *
                            <select class="{{ $control }}" wire:model="form.tipo" required>
                                @foreach ($tiposFormulario as $opcionTipo)
                                    <option value="{{ $opcionTipo->value }}">{{ $opcionTipo->label() }}</option>
                                @endforeach
                            </select>
                            @error('form.tipo') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Monto (CLP) *
                            <input class="{{ $control }}" type="number" inputmode="numeric" min="1" step="1" wire:model="form.monto" required>
                            @error('form.monto') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Fecha *
                            <input class="{{ $control }}" type="date" wire:model="form.fecha" required>
                            @error('form.fecha') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Categoría *
                            <input class="{{ $control }}" type="text" maxlength="100" placeholder="Ej: Ventas, Arriendo, Insumos" wire:model="form.categoria" required>
                            @error('form.categoria') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Método de pago
                            <input class="{{ $control }}" type="text" maxlength="80" placeholder="Efectivo, transferencia, tarjeta…" wire:model="form.metodo_pago">
                            @error('form.metodo_pago') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Referencia o comprobante
                            <input class="{{ $control }}" type="text" maxlength="120" placeholder="N° boleta, factura o comprobante" wire:model="form.referencia">
                            @error('form.referencia') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm sm:col-span-2">Estado *
                            <select class="{{ $control }}" wire:model="form.estado" required>
                                @foreach ($estados as $opcionEstado)
                                    <option value="{{ $opcionEstado['value'] }}">{{ $opcionEstado['label'] }}</option>
                                @endforeach
                            </select>
                            @error('form.estado') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm sm:col-span-2">Nota
                            <textarea class="{{ $control }}" rows="3" maxlength="1000" wire:model="form.nota"></textarea>
                            @error('form.nota') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" class="{{ $button }}" wire:click="cerrar">Cancelar</button>
                        <button type="submit" class="{{ $primary }}" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="guardar">{{ $editando ? 'Guardar cambios' : 'Registrar movimiento' }}</span>
                            <span wire:loading wire:target="guardar">Guardando…</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    @endif
</div>
