@php
    $control = 'min-h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring';
    $button = 'inline-flex min-h-11 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50';
    $primary = 'inline-flex min-h-11 items-center justify-center rounded-md bg-primary px-3 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50';
    $money = static fn ($amount): string => \Illuminate\Support\Number::currency((float) ($amount ?? 0), in: 'CLP', locale: 'es_CL');
    $prioridadColores = [
        'alta' => 'bg-rose-50 text-rose-700',
        'media' => 'bg-amber-50 text-amber-700',
        'baja' => 'bg-slate-100 text-slate-600',
    ];
    $estadoColores = [
        'en_curso' => 'bg-sky-50 text-sky-700',
        'completada' => 'bg-emerald-50 text-emerald-700',
        'vencida' => 'bg-rose-50 text-rose-700',
    ];
    $prioridadesFormulario = \App\Enums\LibroDiario\PrioridadMeta::cases();
@endphp

<div class="mx-auto max-w-screen-2xl space-y-5 px-4 py-5 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-primary">Libro Diario</p>
            <h1 class="text-2xl font-bold">Metas Financieras</h1>
            <p class="text-sm text-muted-foreground">Define objetivos en pesos chilenos y registra tus aportes.</p>
        </div>
        @can('libro-diario.metas.create')
            <button type="button" class="{{ $primary }} w-full justify-center sm:w-auto" wire:click="nuevo">Nueva meta</button>
        @endcan
    </div>

    @if ($mensaje)
        <p class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-700" role="status">{{ $mensaje }}</p>
    @endif

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6" aria-label="Resumen de metas financieras">
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Metas</p>
            <p class="mt-1 text-lg font-bold tabular-nums">{{ $resumen['total_metas'] }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">En curso</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-sky-700">{{ $resumen['en_curso'] }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Completadas</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-emerald-700">{{ $resumen['completadas'] }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Vencidas</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-rose-700">{{ $resumen['vencidas'] }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Aportado</p>
            <p class="mt-1 truncate text-lg font-bold tabular-nums text-emerald-700">{{ $money($resumen['monto_aportado_total']) }}</p>
        </article>
        <article class="rounded-lg border border-border bg-card p-3">
            <p class="text-xs font-medium text-muted-foreground">Avance global</p>
            <p class="mt-1 text-lg font-bold tabular-nums">{{ number_format((float) $resumen['porcentaje_avance'], 1, ',', '.') }}%</p>
        </article>
    </section>

    <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="listado-metas">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="listado-metas" class="text-lg font-semibold">Tus metas</h2>
                <p class="text-sm text-muted-foreground" aria-live="polite">{{ $metas->total() }} metas</p>
            </div>
            <span class="text-xs text-muted-foreground" wire:loading>Actualizando…</span>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <label class="grid gap-1 text-sm">Buscar
                <input class="{{ $control }}" type="search" placeholder="Nombre o categoría" wire:model.live.debounce.350ms="busqueda">
            </label>
            <label class="grid gap-1 text-sm">Estado
                <select class="{{ $control }}" wire:model.live="estadoFiltro">
                    <option value="">Todos los estados</option>
                    @foreach ($estados as $opcionEstado)
                        <option value="{{ $opcionEstado->value }}">{{ $opcionEstado->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm">Prioridad
                <select class="{{ $control }}" wire:model.live="prioridad">
                    <option value="">Todas las prioridades</option>
                    @foreach ($prioridades as $opcionPrioridad)
                        <option value="{{ $opcionPrioridad->value }}">{{ $opcionPrioridad->label() }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="{{ $button }} text-xs" wire:click="limpiarFiltros">Limpiar filtros</button>
        </div>

        @if ($metas->isEmpty())
            <div class="rounded-lg border border-dashed border-border p-8 text-center">
                <p class="text-sm text-muted-foreground">No hay metas que coincidan con estos filtros.</p>
                @can('libro-diario.metas.create')
                    <button type="button" class="{{ $primary }} mt-3" wire:click="nuevo">Crear la primera</button>
                @endcan
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($metas as $item)
                    @php
                        $meta = $item['meta'];
                        $progreso = $item['progreso'];
                        $estadoValor = $progreso['estado']->value;
                        $avanceVisual = min(100, max(0, (float) $progreso['porcentaje_avance']));
                    @endphp
                    <article class="flex flex-col gap-3 rounded-xl border border-border bg-background p-4" wire:key="meta-{{ $meta->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="break-words text-base font-bold">{{ $meta->nombre }}</h3>
                                <p class="text-xs text-muted-foreground">
                                    Límite {{ $meta->fecha_limite->format('d/m/Y') }}
                                    @if ($meta->categoria)
                                        · {{ $meta->categoria }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $prioridadColores[$meta->prioridad->value] ?? 'bg-muted text-foreground' }}">Prioridad {{ $meta->prioridad->label() }}</span>
                                <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $estadoColores[$estadoValor] ?? 'bg-muted text-foreground' }}">{{ $progreso['estado_label'] }}</span>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-xs text-muted-foreground">
                                <span>Avance</span>
                                <span class="font-semibold tabular-nums text-foreground">{{ number_format((float) $progreso['porcentaje_avance'], 1, ',', '.') }}%</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Avance de {{ $meta->nombre }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($avanceVisual) }}">
                                <div class="h-full rounded-full {{ $estadoValor === 'completada' ? 'bg-emerald-600' : ($estadoValor === 'vencida' ? 'bg-rose-600' : 'bg-primary') }}" style="width: {{ $avanceVisual }}%"></div>
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 gap-2 text-sm">
                            <div class="rounded-md bg-muted/60 p-2">
                                <dt class="text-xs text-muted-foreground">Objetivo</dt>
                                <dd class="break-words font-semibold tabular-nums">{{ $money($progreso['monto_objetivo']) }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/60 p-2">
                                <dt class="text-xs text-muted-foreground">Aportado</dt>
                                <dd class="break-words font-semibold tabular-nums text-emerald-700">{{ $money($progreso['monto_aportado']) }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/60 p-2">
                                <dt class="text-xs text-muted-foreground">Restante</dt>
                                <dd class="break-words font-semibold tabular-nums">{{ $money($progreso['monto_restante']) }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/60 p-2">
                                <dt class="text-xs text-muted-foreground">Plazo</dt>
                                <dd class="font-semibold">
                                    @if ($estadoValor === 'completada')
                                        Completada
                                    @elseif ($progreso['dias_restantes'] >= 0)
                                        {{ $progreso['dias_restantes'] }} días
                                    @else
                                        Vencida hace {{ abs($progreso['dias_restantes']) }} días
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        @if ($progreso['ritmo_sugerido'] !== null)
                            <div class="rounded-md border border-border p-2 text-xs">
                                <p class="font-semibold text-muted-foreground">Ritmo sugerido</p>
                                <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 tabular-nums">
                                    <span>Diario: <strong>{{ $money($progreso['ritmo_sugerido']['diario']) }}</strong></span>
                                    <span>Semanal: <strong>{{ $money($progreso['ritmo_sugerido']['semanal']) }}</strong></span>
                                    <span>Mensual: <strong>{{ $money($progreso['ritmo_sugerido']['mensual']) }}</strong></span>
                                </p>
                            </div>
                        @endif

                        <div class="mt-auto flex flex-wrap gap-2">
                            @can('libro-diario.metas.view')
                                <button type="button" class="{{ $button }} flex-1 text-xs" wire:click="abrirAportes({{ $meta->id }})">Aportes</button>
                            @endcan
                            @can('libro-diario.metas.edit')
                                <button type="button" class="{{ $button }} flex-1 text-xs" wire:click="editar({{ $meta->id }})">Editar</button>
                            @endcan
                            @can('libro-diario.metas.delete')
                                <button type="button" class="{{ $button }} flex-1 text-xs text-destructive" wire:click="eliminarMeta({{ $meta->id }})" wire:confirm="¿Eliminar esta meta y sus aportes? Esta acción no se puede deshacer.">Eliminar</button>
                            @endcan
                        </div>
                    </article>
                @endforeach
            </div>

            <div>
                {{ $metas->links() }}
            </div>
        @endif
    </section>

    @if ($formulario)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/60 p-2 backdrop-blur-sm sm:items-center sm:p-4" wire:keydown.escape.window="cerrar">
            <section class="w-full max-w-xl rounded-2xl border border-border bg-card shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="meta-form-titulo" x-trap.noscroll="true">
                <header class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5">
                    <div>
                        <h2 id="meta-form-titulo" class="text-lg font-bold">{{ $editando ? 'Editar meta financiera' : 'Nueva meta financiera' }}</h2>
                        <p class="text-xs text-muted-foreground">Los montos se ingresan en pesos chilenos (CLP), sin decimales.</p>
                    </div>
                    <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs" wire:click="cerrar" aria-label="Cerrar formulario">Cerrar</button>
                </header>

                <form wire:submit="guardar" class="space-y-4 p-4 sm:p-5">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm sm:col-span-2">Nombre *
                            <input class="{{ $control }}" type="text" maxlength="150" placeholder="Ej: Fondo de emergencia" wire:model="form.nombre" required>
                            @error('form.nombre') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Monto objetivo (CLP) *
                            <input class="{{ $control }}" type="number" inputmode="numeric" min="1" step="1" wire:model="form.monto_objetivo" required>
                            @error('form.monto_objetivo') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Fecha límite *
                            <input class="{{ $control }}" type="date" wire:model="form.fecha_limite" required>
                            @error('form.fecha_limite') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Prioridad *
                            <select class="{{ $control }}" wire:model="form.prioridad" required>
                                @foreach ($prioridadesFormulario as $opcionPrioridad)
                                    <option value="{{ $opcionPrioridad->value }}">{{ $opcionPrioridad->label() }}</option>
                                @endforeach
                            </select>
                            @error('form.prioridad') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                        <label class="grid gap-1 text-sm">Categoría
                            <input class="{{ $control }}" type="text" maxlength="100" placeholder="Ej: Ahorro, Operaciones" wire:model="form.categoria">
                            @error('form.categoria') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" class="{{ $button }}" wire:click="cerrar">Cancelar</button>
                        <button type="submit" class="{{ $primary }}" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="guardar">{{ $editando ? 'Guardar cambios' : 'Crear meta' }}</span>
                            <span wire:loading wire:target="guardar">Guardando…</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    @if ($aportesMetaId !== null && $metaSeleccionada !== null && $progresoSeleccionado !== null)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/60 p-2 backdrop-blur-sm sm:items-center sm:p-4" wire:keydown.escape.window="cerrarAportes">
            <section class="w-full max-w-3xl rounded-2xl border border-border bg-card shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="aportes-titulo" x-trap.noscroll="true">
                <header class="flex items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5">
                    <div class="min-w-0">
                        <h2 id="aportes-titulo" class="truncate text-lg font-bold">Aportes · {{ $metaSeleccionada->nombre }}</h2>
                        <p class="text-xs text-muted-foreground">
                            Aportado {{ $money($progresoSeleccionado['monto_aportado']) }} de {{ $money($progresoSeleccionado['monto_objetivo']) }}
                            · {{ number_format((float) $progresoSeleccionado['porcentaje_avance'], 1, ',', '.') }}%
                        </p>
                    </div>
                    <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs" wire:click="cerrarAportes" aria-label="Cerrar aportes">Cerrar</button>
                </header>

                <div class="max-h-[80dvh] space-y-5 overflow-y-auto p-4 sm:p-5">
                    @can('libro-diario.aportes.create')
                        <form wire:submit="guardarAporte" class="space-y-3 rounded-lg border border-border bg-background p-3">
                            <h3 class="text-sm font-semibold">Registrar aporte</h3>
                            <p class="text-xs text-muted-foreground">
                                Puedes vincular un ingreso confirmado (se usa su monto y fecha) o registrar un aporte manual. Los aportes son seguimientos y no crean movimientos de caja.
                            </p>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="grid gap-1 text-sm sm:col-span-2">Vincular ingreso confirmado
                                    <select class="{{ $control }}" wire:model.live="aporteMovimientoId">
                                        <option value="">Sin vincular (aporte manual)</option>
                                        @foreach ($ingresosDisponibles as $ingreso)
                                            <option value="{{ $ingreso->id }}">
                                                {{ $money($ingreso->monto) }} · {{ $ingreso->fecha->format('d/m/Y') }} · {{ $ingreso->categoria }}@if ($ingreso->referencia) · {{ $ingreso->referencia }}@endif
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('aporteMovimientoId') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                                </label>

                                @if ($aporteMovimientoId === '')
                                    <label class="grid gap-1 text-sm">Monto (CLP) *
                                        <input class="{{ $control }}" type="number" inputmode="numeric" min="1" step="1" wire:model="aporteMonto" required>
                                        @error('aporteMonto') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="grid gap-1 text-sm">Fecha *
                                        <input class="{{ $control }}" type="date" wire:model="aporteFecha" required>
                                        @error('aporteFecha') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                                    </label>
                                @else
                                    <p class="text-xs text-muted-foreground sm:col-span-2">Se registrará el monto y la fecha del movimiento seleccionado.</p>
                                @endif

                                <label class="grid gap-1 text-sm sm:col-span-2">Nota
                                    <textarea class="{{ $control }}" rows="2" maxlength="500" wire:model="aporteNota"></textarea>
                                    @error('aporteNota') <span class="text-xs text-destructive" role="alert">{{ $message }}</span> @enderror
                                </label>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="{{ $primary }}" wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="guardarAporte">Registrar aporte</span>
                                    <span wire:loading wire:target="guardarAporte">Registrando…</span>
                                </button>
                            </div>
                        </form>
                    @endcan

                    <div class="space-y-2">
                        <h3 class="text-sm font-semibold">Historial de aportes ({{ $aportes->count() }})</h3>
                        @if ($aportes->isEmpty())
                            <p class="rounded-lg border border-dashed border-border p-6 text-center text-sm text-muted-foreground">Aún no hay aportes registrados para esta meta.</p>
                        @else
                            <ul class="divide-y divide-border rounded-lg border border-border">
                                @foreach ($aportes as $aporte)
                                    <li class="flex flex-wrap items-start justify-between gap-3 p-3" wire:key="aporte-{{ $aporte->id }}">
                                        <div class="min-w-0">
                                            <p class="font-semibold tabular-nums">{{ $money($aporte->monto) }} <span class="text-xs font-normal text-muted-foreground">· {{ $aporte->fecha->format('d/m/Y') }}</span></p>
                                            <div class="mt-1 flex flex-wrap gap-1.5 text-xs">
                                                @if ($aporte->movimiento_id)
                                                    <span class="inline-flex rounded-full bg-violet-50 px-2 py-0.5 font-semibold text-violet-700">Vinculado a ingreso #{{ $aporte->movimiento_id }}</span>
                                                @else
                                                    <span class="inline-flex rounded-full bg-muted px-2 py-0.5 text-muted-foreground">Aporte manual</span>
                                                @endif
                                            </div>
                                            @if ($aporte->nota)
                                                <p class="mt-1 break-words text-xs text-muted-foreground">{{ $aporte->nota }}</p>
                                            @endif
                                        </div>
                                        @can('libro-diario.aportes.delete')
                                            <button type="button" class="{{ $button }} min-h-9 px-2 py-1 text-xs text-destructive" wire:click="eliminarAporte({{ $aporte->id }})" wire:confirm="¿Eliminar este aporte?">Eliminar</button>
                                        @endcan
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    @endif
</div>
