@php
    $control = 'min-h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-2 focus-visible:outline-ring';
    $button = 'inline-flex min-h-11 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50';
    $money = static fn ($amount): string => \Illuminate\Support\Number::currency((float) ($amount ?? 0), in: 'CLP', locale: 'es_CL');
    $resumen = $reporte['resumen'];
    $flujo = $reporte['flujo_caja'];
    $categorias = $reporte['categorias'];
    $metas = $reporte['metas'];
    $maximoFlujo = max(1, (int) $flujo['maximo']);
    $estadoColores = [
        'en_curso' => 'bg-sky-50 text-sky-700',
        'completada' => 'bg-emerald-50 text-emerald-700',
        'vencida' => 'bg-rose-50 text-rose-700',
    ];
    $agrupaciones = [
        'dia' => 'Diario',
        'semana' => 'Semanal',
        'mes' => 'Mensual',
    ];
@endphp

<div class="mx-auto max-w-screen-2xl space-y-5 px-4 py-5 sm:px-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-primary">Libro Diario</p>
            <h1 class="text-2xl font-bold">Gráficos y Reportes</h1>
            <p class="text-sm text-muted-foreground">Flujo de caja, desglose de salidas y avance de metas con datos confirmados.</p>
        </div>
        <span class="text-xs text-muted-foreground" wire:loading>Actualizando…</span>
    </div>

    <section class="space-y-3 rounded-lg border border-border bg-card p-4" aria-labelledby="filtros-reporte">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="filtros-reporte" class="text-sm font-semibold">Período de análisis</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs" wire:click="preset7">Últimos 7 días</button>
                <button type="button" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs" wire:click="preset30">Últimos 30 días</button>
                <button type="button" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs" wire:click="presetMesActual">Mes actual</button>
                <button type="button" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs" wire:click="presetMesAnterior">Mes anterior</button>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <label class="grid gap-1 text-sm">Desde
                <input class="{{ $control }}" type="date" wire:model.live="desde">
            </label>
            <label class="grid gap-1 text-sm">Hasta
                <input class="{{ $control }}" type="date" wire:model.live="hasta">
            </label>
            <label class="grid gap-1 text-sm">Agrupación
                <select class="{{ $control }}" wire:model.live="agrupacion">
                    @foreach ($agrupaciones as $valor => $etiqueta)
                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <p class="text-xs text-muted-foreground">Mostrando del {{ \Carbon\CarbonImmutable::parse($reporte['desde'])->format('d/m/Y') }} al {{ \Carbon\CarbonImmutable::parse($reporte['hasta'])->format('d/m/Y') }}. Rango máximo: 366 días.</p>
    </section>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6" aria-label="Resumen del período">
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
    <p class="-mt-2 text-xs text-muted-foreground">{{ $resumen['cantidad'] }} movimiento(s) confirmado(s) en el período.</p>

    <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="flujo-caja">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="flujo-caja" class="text-lg font-semibold">Flujo de caja</h2>
                <p class="text-sm text-muted-foreground">Ingresos versus salidas (egresos + gastos + pagos) por {{ strtolower($agrupaciones[$flujo['agrupacion']] ?? 'diario') }}.</p>
            </div>
            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-emerald-600"></span> Ingresos</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-rose-600"></span> Salidas</span>
            </div>
        </div>

        <figure class="space-y-2">
            <figcaption class="sr-only">Gráfico de ingresos y salidas por período. Los datos numéricos completos están disponibles en la tabla siguiente.</figcaption>
            @if ($flujo['items'] === [])
                <p class="rounded-lg border border-dashed border-border p-6 text-center text-sm text-muted-foreground">No hay períodos para graficar en este rango.</p>
            @else
                <div class="overflow-x-auto pb-2" aria-hidden="true">
                    <div class="flex min-w-full items-end gap-3" style="min-width: {{ max(100, count($flujo['items']) * 3.5) }}rem;">
                        @foreach ($flujo['items'] as $item)
                            @php
                                $alturaIngresos = $item['ingresos'] > 0 ? max(4, round(($item['ingresos'] / $maximoFlujo) * 100, 1)) : 0;
                                $alturaSalidas = $item['salidas'] > 0 ? max(4, round(($item['salidas'] / $maximoFlujo) * 100, 1)) : 0;
                            @endphp
                            <div class="flex min-w-14 flex-1 flex-col items-center gap-1" wire:key="barra-{{ $item['clave'] }}">
                                <div class="flex h-44 w-full items-end justify-center gap-1">
                                    <div class="w-1/3 max-w-5 rounded-t-sm bg-emerald-600" style="height: {{ $alturaIngresos }}%" title="Ingresos: {{ $money($item['ingresos']) }}"></div>
                                    <div class="w-1/3 max-w-5 rounded-t-sm bg-rose-600" style="height: {{ $alturaSalidas }}%" title="Salidas: {{ $money($item['salidas']) }}"></div>
                                </div>
                                <span class="w-full truncate text-center text-[10px] text-muted-foreground" title="{{ $item['etiqueta'] }}">{{ $item['etiqueta'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">Máximo del período: {{ $money($flujo['maximo']) }}. Pasa el cursor o consulta la tabla de datos para ver cifras exactas.</p>
            @endif
        </figure>

        @if ($flujo['items'] !== [])
            <details class="rounded-lg border border-border bg-background p-3">
                <summary class="cursor-pointer text-sm font-semibold">Ver datos numéricos del flujo de caja</summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <caption class="sr-only">Ingresos, salidas y flujo neto por período</caption>
                        <thead class="border-b border-border bg-muted/50">
                            <tr>
                                <th scope="col" class="px-3 py-2">Período</th>
                                <th scope="col" class="px-3 py-2 text-right">Ingresos</th>
                                <th scope="col" class="px-3 py-2 text-right">Egresos</th>
                                <th scope="col" class="px-3 py-2 text-right">Gastos</th>
                                <th scope="col" class="px-3 py-2 text-right">Pagos</th>
                                <th scope="col" class="px-3 py-2 text-right">Salidas</th>
                                <th scope="col" class="px-3 py-2 text-right">Neto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($flujo['items'] as $item)
                                <tr>
                                    <th scope="row" class="px-3 py-2 font-medium">{{ $item['etiqueta'] }}</th>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-emerald-700">{{ $money($item['ingresos']) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $money($item['egresos']) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $money($item['gastos']) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $money($item['pagos']) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-rose-700">{{ $money($item['salidas']) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-semibold tabular-nums {{ $item['neto'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($item['neto']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="desglose-categorias">
            <div>
                <h2 id="desglose-categorias" class="text-lg font-semibold">Salidas por categoría</h2>
                <p class="text-sm text-muted-foreground">Egresos, gastos y pagos confirmados · Total {{ $money($categorias['total']) }}</p>
            </div>

            @if ($categorias['items'] === [])
                <p class="rounded-lg border border-dashed border-border p-6 text-center text-sm text-muted-foreground">No hay salidas confirmadas en el período seleccionado.</p>
            @else
                <div class="space-y-3" aria-hidden="true">
                    @foreach ($categorias['items'] as $item)
                        <div class="space-y-1" wire:key="cat-{{ md5($item['categoria']) }}">
                            <div class="flex items-center justify-between gap-2 text-sm">
                                <span class="min-w-0 break-words font-medium">{{ $item['categoria'] }}</span>
                                <span class="shrink-0 tabular-nums text-muted-foreground">{{ number_format((float) $item['porcentaje'], 1, ',', '.') }}%</span>
                            </div>
                            <div class="h-3 w-full overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-amber-500" style="width: {{ min(100, max(0, (float) $item['porcentaje'])) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <details class="rounded-lg border border-border bg-background p-3">
                    <summary class="cursor-pointer text-sm font-semibold">Ver datos numéricos por categoría</summary>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[420px] text-left text-sm">
                            <caption class="sr-only">Monto y porcentaje de salidas por categoría</caption>
                            <thead class="border-b border-border bg-muted/50">
                                <tr>
                                    <th scope="col" class="px-3 py-2">Categoría</th>
                                    <th scope="col" class="px-3 py-2 text-right">Movimientos</th>
                                    <th scope="col" class="px-3 py-2 text-right">Monto</th>
                                    <th scope="col" class="px-3 py-2 text-right">%</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($categorias['items'] as $item)
                                    <tr>
                                        <th scope="row" class="px-3 py-2 font-medium">{{ $item['categoria'] }}</th>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ $item['cantidad'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $money($item['monto']) }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ number_format((float) $item['porcentaje'], 1, ',', '.') }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </section>

        <section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="progreso-metas">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="progreso-metas" class="text-lg font-semibold">Avance de metas</h2>
                    <p class="text-sm text-muted-foreground">{{ $metas['resumen']['completadas'] }} completadas · {{ $metas['resumen']['en_curso'] }} en curso · {{ $metas['resumen']['vencidas'] }} vencidas</p>
                </div>
                <a href="{{ route('libro-diario.metas.index') }}" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs">Ir a metas</a>
            </div>

            @if ($metas['items'] === [])
                <p class="rounded-lg border border-dashed border-border p-6 text-center text-sm text-muted-foreground">Aún no hay metas financieras registradas.</p>
            @else
                <p class="text-xs text-muted-foreground">Aportado {{ $money($metas['resumen']['monto_aportado_total']) }} de {{ $money($metas['resumen']['monto_objetivo_total']) }} · {{ number_format((float) $metas['resumen']['porcentaje_avance'], 1, ',', '.') }}% global</p>
                <ul class="space-y-3">
                    @foreach ($metas['items'] as $meta)
                        @php $avanceVisual = min(100, max(0, (float) $meta['porcentaje_avance'])); @endphp
                        <li class="space-y-1.5 rounded-lg border border-border bg-background p-3" wire:key="meta-grafico-{{ $meta['meta_id'] }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold">{{ $meta['nombre'] }}</p>
                                    <p class="text-xs text-muted-foreground">Límite {{ \Carbon\CarbonImmutable::parse($meta['fecha_limite'])->format('d/m/Y') }} · Restante {{ $money($meta['monto_restante']) }}</p>
                                </div>
                                <span class="inline-flex shrink-0 rounded-full px-2 py-1 text-xs font-semibold {{ $estadoColores[$meta['estado']] ?? 'bg-muted text-foreground' }}">{{ $meta['estado_label'] }}</span>
                            </div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="tabular-nums font-semibold">{{ number_format((float) $meta['porcentaje_avance'], 1, ',', '.') }}%</span>
                                <span class="tabular-nums text-muted-foreground">{{ $money($meta['monto_aportado']) }} / {{ $money($meta['monto_objetivo']) }}</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Avance de {{ $meta['nombre'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($avanceVisual) }}">
                                <div class="h-full rounded-full {{ $meta['estado'] === 'completada' ? 'bg-emerald-600' : ($meta['estado'] === 'vencida' ? 'bg-rose-600' : 'bg-primary') }}" style="width: {{ $avanceVisual }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
