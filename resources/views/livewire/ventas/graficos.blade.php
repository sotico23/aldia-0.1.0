@php
    $actuales = $metricas['actuales'];
    $proyeccion = $metricas['proyeccion'];
    $resumen = $metricas['resumen'];
    $unidades = match ($periodo) {
        'dia' => ['día', 'días'],
        'semana' => ['semana', 'semanas'],
        default => ['mes', 'meses'],
    };
    $compacto = static function (float $valor): string {
        $absoluto = abs($valor);
        if ($absoluto >= 1_000_000_000) {
            return number_format($valor / 1_000_000_000, 1, ',', '.').' MM';
        }
        if ($absoluto >= 1_000_000) {
            return number_format($valor / 1_000_000, 1, ',', '.').' M';
        }
        if ($absoluto >= 1_000) {
            return number_format($valor / 1_000, 0, ',', '.').' k';
        }

        return number_format($valor, 0, ',', '.');
    };
    $coordenada = static fn (float $valor): string => number_format($valor, 1, '.', '');
    $formatearVariacion = static function (?float $variacion): string {
        if ($variacion === null) {
            return '—';
        }

        return ($variacion >= 0 ? '+' : '').number_format($variacion, 1, ',', '.').'%';
    };
    $colorVariacion = static function (?float $variacion): string {
        if ($variacion === null) {
            return 'text-muted-foreground';
        }

        return $variacion >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-destructive';
    };

    $ancho = 640;
    $alto = 240;
    $padIzq = 68;
    $padDer = 12;
    $padSup = 16;
    $padInf = 34;
    $plotW = $ancho - $padIzq - $padDer;
    $plotH = $alto - $padSup - $padInf;
    $baseY = $padSup + $plotH;
    $ticksY = [0 => $baseY, 0.5 => $baseY - ($plotH * 0.5), 1 => $padSup];

    $nActuales = max(1, count($actuales));
    $maxActual = max(1.0, ((float) (collect($actuales)->max('monto') ?? 0)) * 1.15);
    $slot = $plotW / $nActuales;
    $barraW = min(52.0, $slot * 0.56);
    $barras = collect($actuales)->values()->map(function (array $punto, int $i) use ($padIzq, $slot, $barraW, $baseY, $plotH, $maxActual): array {
        $altura = max(0.0, ((float) $punto['monto']) / $maxActual * $plotH);

        return [
            ...$punto,
            'x' => $padIzq + ($slot * $i) + (($slot - $barraW) / 2),
            'y' => $baseY - $altura,
            'ancho' => $barraW,
            'alto' => $altura,
            'centro' => $padIzq + ($slot * $i) + ($slot / 2),
        ];
    });

    $etiquetasLinea = collect($actuales)->pluck('label')->concat(collect($proyeccion)->pluck('label'))->values();
    $valoresLinea = collect($actuales)->pluck('monto')->concat(collect($proyeccion)->pluck('monto'))->values();
    $nLinea = max(1, $etiquetasLinea->count());
    $maxLinea = max(1.0, ((float) ($valoresLinea->max() ?? 0)) * 1.15);
    $slotLinea = $plotW / $nLinea;
    $puntosLinea = $valoresLinea->values()->map(function (float $valor, int $i) use ($padIzq, $slotLinea, $baseY, $plotH, $maxLinea, $etiquetasLinea): array {
        return [
            'x' => $padIzq + ($slotLinea * ($i + 0.5)),
            'y' => $baseY - (max(0.0, (float) $valor) / $maxLinea * $plotH),
            'valor' => (float) $valor,
            'label' => $etiquetasLinea[$i] ?? '',
        ];
    });
    $puntosActuales = $puntosLinea->take(count($actuales))->values();
    $puntosFuturos = $puntosLinea->slice(max(0, count($actuales) - 1))->values();
    $polylinea = static fn ($puntos): string => collect($puntos)
        ->map(fn (array $punto): string => $coordenada((float) $punto['x']).','.$coordenada((float) $punto['y']))
        ->implode(' ');
    $areaActual = $puntosActuales->isEmpty()
        ? ''
        : $polylinea($puntosActuales).' '.$coordenada((float) $puntosActuales->last()['x']).','.$coordenada($baseY).' '.$coordenada((float) $puntosActuales->first()['x']).','.$coordenada($baseY);
    $separadorX = $padIzq + ($slotLinea * count($actuales));
    $porcentajePagado = $resumen['monto_actual'] > 0 ? ($resumen['pagado_actual'] / $resumen['monto_actual']) * 100 : null;
@endphp

<section class="space-y-4 rounded-lg border border-border bg-card p-4" aria-labelledby="metricas-ventas">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 id="metricas-ventas" class="font-semibold">Métricas de ventas</h2>
            <p class="text-sm text-muted-foreground">Rendimiento actual y proyección por {{ $unidades[0] }}.</p>
        </div>
        <select wire:model.live="periodo" class="{{ $control }}" aria-label="Periodo del gráfico">
            <option value="mes">Por mes</option>
            <option value="semana">Por semana</option>
            <option value="dia">Por día</option>
        </select>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div class="space-y-3 rounded-lg border border-border bg-background p-4">
            <div>
                <h3 class="text-sm font-semibold">Métricas actuales</h3>
                <p class="text-xs text-muted-foreground">Últimos {{ count($actuales) }} {{ $unidades[1] }}</p>
            </div>

            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Ventas {{ $unidades[0] }} actual</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums [overflow-wrap:anywhere]">{{ $money($resumen['monto_actual']) }}</dd>
                    <dd class="text-[11px] {{ $colorVariacion($resumen['variacion_actual']) }}">{{ $formatearVariacion($resumen['variacion_actual']) }} vs anterior</dd>
                </div>
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Transacciones</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums">{{ $resumen['cantidad_actual'] }}</dd>
                    <dd class="text-[11px] text-muted-foreground">En el {{ $unidades[0] }} actual</dd>
                </div>
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Ticket promedio</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums [overflow-wrap:anywhere]">{{ $money($resumen['ticket_promedio']) }}</dd>
                    <dd class="text-[11px] text-muted-foreground">Por venta</dd>
                </div>
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Pagado</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums [overflow-wrap:anywhere]">{{ $money($resumen['pagado_actual']) }}</dd>
                    <dd class="text-[11px] text-muted-foreground">{{ $porcentajePagado === null ? '—' : number_format($porcentajePagado, 0, ',', '.').'%' }} cobrado</dd>
                </div>
            </dl>

            <div class="overflow-x-auto">
                <svg viewBox="0 0 {{ $ancho }} {{ $alto }}" class="h-auto w-full min-w-[520px]" role="img" aria-label="Gráfico de ventas actuales por {{ $unidades[0] }}">
                    @foreach($ticksY as $fraccion => $y)
                        <line x1="{{ $padIzq }}" y1="{{ $coordenada((float) $y) }}" x2="{{ $ancho - $padDer }}" y2="{{ $coordenada((float) $y) }}" stroke="var(--border)" stroke-width="1" @if($fraccion > 0) stroke-dasharray="4 4" @endif />
                        <text x="{{ $padIzq - 8 }}" y="{{ $coordenada((float) $y + 4) }}" text-anchor="end" font-size="11" fill="var(--muted-foreground)">{{ $compacto($maxActual * $fraccion) }}</text>
                    @endforeach

                    @foreach($barras as $barra)
                        <g>
                            <title>{{ $barra['label'] }}: {{ $money($barra['monto']) }} ({{ $barra['cantidad'] }} ventas)</title>
                            <rect x="{{ $coordenada($barra['x']) }}" y="{{ $coordenada($barra['y']) }}" width="{{ $coordenada($barra['ancho']) }}" height="{{ $coordenada($barra['alto']) }}" rx="4" fill="var(--chart-1)" fill-opacity="{{ $loop->last ? '0.95' : '0.45' }}" />
                            @if($barra['alto'] > 0)
                                <text x="{{ $coordenada($barra['centro']) }}" y="{{ $coordenada($barra['y'] - 5) }}" text-anchor="middle" font-size="10" fill="var(--foreground)">{{ $compacto($barra['monto']) }}</text>
                            @endif
                            <text x="{{ $coordenada($barra['centro']) }}" y="{{ $alto - 12 }}" text-anchor="middle" font-size="11" fill="var(--muted-foreground)">{{ $barra['label'] }}</text>
                        </g>
                    @endforeach
                </svg>
            </div>

            @if(collect($actuales)->sum('monto') <= 0)
                <p class="text-xs text-muted-foreground">Aún no hay ventas registradas en estos {{ $unidades[1] }}.</p>
            @endif
        </div>

        <div class="space-y-3 rounded-lg border border-border bg-background p-4">
            <div>
                <h3 class="text-sm font-semibold">Métricas a proyección</h3>
                <p class="text-xs text-muted-foreground">Tendencia estimada para los próximos {{ count($proyeccion) }} {{ $unidades[1] }}</p>
            </div>

            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Próximo {{ $unidades[0] }} @if(! empty($proyeccion[0]['label']))({{ $proyeccion[0]['label'] }})@endif</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums [overflow-wrap:anywhere]">{{ $money($resumen['proximo_monto']) }}</dd>
                    <dd class="text-[11px] {{ $colorVariacion($resumen['variacion_proyectada']) }}">{{ $formatearVariacion($resumen['variacion_proyectada']) }} vs actual</dd>
                </div>
                <div class="rounded-md border border-border bg-card p-2.5">
                    <dt class="text-[11px] text-muted-foreground">Total próximos {{ count($proyeccion) }} {{ $unidades[1] }}</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums [overflow-wrap:anywhere]">{{ $money($resumen['total_proyectado']) }}</dd>
                    <dd class="text-[11px] text-muted-foreground">Promedio {{ $money(count($proyeccion) > 0 ? $resumen['total_proyectado'] / count($proyeccion) : 0) }}</dd>
                </div>
                <div class="col-span-2 rounded-md border border-border bg-card p-2.5 sm:col-span-1">
                    <dt class="text-[11px] text-muted-foreground">Variación estimada</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums {{ $colorVariacion($resumen['variacion_proyectada']) }}">{{ $formatearVariacion($resumen['variacion_proyectada']) }}</dd>
                    <dd class="text-[11px] text-muted-foreground">Sobre el {{ $unidades[0] }} actual</dd>
                </div>
            </dl>

            <div class="overflow-x-auto">
                <svg viewBox="0 0 {{ $ancho }} {{ $alto }}" class="h-auto w-full min-w-[520px]" role="img" aria-label="Gráfico de proyección de ventas por {{ $unidades[0] }}">
                    @foreach($ticksY as $fraccion => $y)
                        <line x1="{{ $padIzq }}" y1="{{ $coordenada((float) $y) }}" x2="{{ $ancho - $padDer }}" y2="{{ $coordenada((float) $y) }}" stroke="var(--border)" stroke-width="1" @if($fraccion > 0) stroke-dasharray="4 4" @endif />
                        <text x="{{ $padIzq - 8 }}" y="{{ $coordenada((float) $y + 4) }}" text-anchor="end" font-size="11" fill="var(--muted-foreground)">{{ $compacto($maxLinea * $fraccion) }}</text>
                    @endforeach

                    <line x1="{{ $coordenada($separadorX) }}" y1="{{ $padSup }}" x2="{{ $coordenada($separadorX) }}" y2="{{ $baseY }}" stroke="var(--border)" stroke-width="1" stroke-dasharray="4 4" />

                    @if($areaActual !== '')
                        <polygon points="{{ $areaActual }}" fill="var(--chart-1)" fill-opacity="0.10" />
                    @endif

                    <polyline points="{{ $polylinea($puntosActuales) }}" fill="none" stroke="var(--chart-1)" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                    <polyline points="{{ $polylinea($puntosFuturos) }}" fill="none" stroke="var(--chart-2)" stroke-width="2.5" stroke-dasharray="6 5" stroke-linejoin="round" stroke-linecap="round" />

                    @foreach($puntosActuales as $punto)
                        <g>
                            <title>{{ $punto['label'] }}: {{ $money($punto['valor']) }} (actual)</title>
                            <circle cx="{{ $coordenada($punto['x']) }}" cy="{{ $coordenada($punto['y']) }}" r="3.5" fill="var(--chart-1)" />
                        </g>
                    @endforeach

                    @foreach($puntosFuturos->slice(1) as $punto)
                        <g>
                            <title>{{ $punto['label'] }}: {{ $money($punto['valor']) }} (proyección)</title>
                            <circle cx="{{ $coordenada($punto['x']) }}" cy="{{ $coordenada($punto['y']) }}" r="4" fill="var(--card)" stroke="var(--chart-2)" stroke-width="2" />
                        </g>
                    @endforeach

                    @foreach($puntosLinea as $punto)
                        <text x="{{ $coordenada($punto['x']) }}" y="{{ $alto - 12 }}" text-anchor="middle" font-size="10" fill="var(--muted-foreground)">{{ $punto['label'] }}</text>
                    @endforeach
                </svg>
            </div>

            <div class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full bg-[var(--chart-1)]"></span>Actual</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full border-t-2 border-dashed border-[var(--chart-2)]"></span>Proyección</span>
            </div>
        </div>
    </div>
</section>
