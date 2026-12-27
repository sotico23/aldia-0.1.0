@php
    $button = 'inline-flex min-h-11 items-center justify-center rounded-md border border-input bg-background px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50';
    $money = static fn ($amount): string => \Illuminate\Support\Number::currency((float) ($amount ?? 0), in: 'CLP', locale: 'es_CL');
    $resumen = $resultado['resumen'];
    $anterior = $resultado['resumen_anterior'];
    $desde = \Carbon\CarbonImmutable::parse($resultado['periodo']['desde'])->format('d/m/Y');
    $hasta = \Carbon\CarbonImmutable::parse($resultado['periodo']['hasta'])->format('d/m/Y');
    $comparacionDesde = \Carbon\CarbonImmutable::parse($resultado['comparacion']['desde'])->format('d/m/Y');
    $comparacionHasta = \Carbon\CarbonImmutable::parse($resultado['comparacion']['hasta'])->format('d/m/Y');
    $variacion = static function (int $actual, int $anterior): ?float {
        if ($anterior === 0) {
            return $actual === 0 ? 0.0 : null;
        }

        return round((($actual - $anterior) / abs($anterior)) * 100, 1);
    };
    $formatearVariacion = static function (?float $valor): string {
        if ($valor === null) {
            return 'Sin base anterior';
        }

        if (abs($valor) < 0.05) {
            return 'Sin cambio';
        }

        return ($valor > 0 ? '+' : '').number_format($valor, 1, ',', '.').'%';
    };
    $tipoColores = [
        'alerta' => 'border-l-rose-600 bg-rose-50/40',
        'recomendacion' => 'border-l-amber-500 bg-amber-50/40',
        'logro' => 'border-l-emerald-600 bg-emerald-50/40',
        'informacion' => 'border-l-sky-500 bg-sky-50/40',
    ];
    $tipoBadges = [
        'alerta' => 'bg-rose-100 text-rose-800',
        'recomendacion' => 'bg-amber-100 text-amber-800',
        'logro' => 'bg-emerald-100 text-emerald-800',
        'informacion' => 'bg-sky-100 text-sky-800',
    ];
    $tipoLabels = [
        'alerta' => 'Alerta',
        'recomendacion' => 'Recomendación',
        'logro' => 'Logro',
        'informacion' => 'Información',
    ];
    $prioridadBadges = [
        'alta' => 'bg-rose-100 text-rose-800',
        'media' => 'bg-amber-100 text-amber-800',
        'baja' => 'bg-slate-100 text-slate-700',
    ];
    $metricas = [
        ['key' => 'ingresos', 'label' => 'Ingresos', 'color' => 'text-emerald-700'],
        ['key' => 'salidas_totales', 'label' => 'Salidas totales', 'color' => 'text-rose-700'],
        ['key' => 'saldo_neto', 'label' => 'Saldo neto', 'color' => $resumen['saldo_neto'] >= 0 ? 'text-emerald-700' : 'text-rose-700'],
    ];
@endphp

<div class="mx-auto max-w-screen-2xl space-y-5 px-4 py-5 sm:px-6">
    <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-primary">Libro Diario</p>
        <h1 class="text-2xl font-bold">Consejos de Administración</h1>
        <p class="text-sm text-muted-foreground">Recomendaciones deterministas generadas a partir de tus movimientos y metas, con buenas prácticas de administración.</p>
    </div>

    <section class="rounded-lg border border-border bg-card p-4" aria-labelledby="periodo-analisis">
        <h2 id="periodo-analisis" class="text-sm font-semibold">Período analizado</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            Últimos 30 días: <strong class="text-foreground">{{ $desde }}</strong> al <strong class="text-foreground">{{ $hasta }}</strong>.
            Comparado con los 30 días anteriores: {{ $comparacionDesde }} al {{ $comparacionHasta }}.
        </p>
    </section>

    <section class="grid grid-cols-1 gap-3 md:grid-cols-3" aria-label="Comparación del período">
        @foreach ($metricas as $metrica)
            @php
                $valorActual = (int) $resumen[$metrica['key']];
                $valorAnterior = (int) $anterior[$metrica['key']];
                $cambio = $variacion($valorActual, $valorAnterior);
            @endphp
            <article class="rounded-lg border border-border bg-card p-4" wire:key="metrica-{{ $metrica['key'] }}">
                <p class="text-xs font-medium text-muted-foreground">{{ $metrica['label'] }}</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums {{ $metrica['color'] }}">{{ $money($valorActual) }}</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Período anterior: <span class="tabular-nums">{{ $money($valorAnterior) }}</span>
                    · Variación: <span class="font-semibold tabular-nums">{{ $formatearVariacion($cambio) }}</span>
                </p>
            </article>
        @endforeach
    </section>
    <p class="-mt-2 text-xs text-muted-foreground">Solo se consideran movimientos confirmados. {{ $resumen['cantidad'] }} movimiento(s) en el período actual y {{ $anterior['cantidad'] }} en el anterior.</p>

    <section class="space-y-4" aria-labelledby="listado-consejos">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="listado-consejos" class="text-lg font-semibold">Recomendaciones ({{ count($resultado['consejos']) }})</h2>
                <p class="text-sm text-muted-foreground">Ordenadas por prioridad y tipo de alerta.</p>
            </div>
            <span class="text-xs text-muted-foreground" wire:loading>Actualizando…</span>
        </div>

        @if ($resultado['consejos'] === [])
            <div class="rounded-lg border border-dashed border-border p-8 text-center">
                <p class="text-sm text-muted-foreground">No hay recomendaciones para mostrar en este momento.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                @foreach ($resultado['consejos'] as $consejo)
                    <article class="flex flex-col gap-3 rounded-xl border border-border border-l-4 p-4 {{ $tipoColores[$consejo['tipo']] ?? 'border-l-slate-400 bg-card' }}" wire:key="consejo-{{ $consejo['clave'] }}">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $tipoBadges[$consejo['tipo']] ?? 'bg-muted text-foreground' }}">{{ $tipoLabels[$consejo['tipo']] ?? ucfirst($consejo['tipo']) }}</span>
                            <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $prioridadBadges[$consejo['prioridad']] ?? 'bg-muted text-foreground' }}">Prioridad {{ $consejo['prioridad'] }}</span>
                            @if (! empty($consejo['categoria']))
                                <span class="inline-flex rounded-full bg-background/70 px-2 py-1 text-xs font-medium text-muted-foreground">Categoría: {{ $consejo['categoria'] }}</span>
                            @endif
                        </div>

                        <div>
                            <h3 class="text-base font-bold">{{ $consejo['titulo'] }}</h3>
                            <p class="mt-1 break-words text-sm text-foreground/90">{{ $consejo['mensaje'] }}</p>
                        </div>

                        <div class="rounded-md bg-background/70 p-3 text-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Acción sugerida</p>
                            <p class="mt-1 break-words">{{ $consejo['accion_sugerida'] }}</p>
                        </div>

                        <div class="mt-auto flex flex-wrap gap-2">
                            @if (! empty($consejo['meta_id']))
                                <a href="{{ route('libro-diario.metas.index') }}" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs">Revisar meta</a>
                            @endif
                            @if (! empty($consejo['categoria']) || in_array($consejo['clave'], ['flujo_negativo', 'sin_ingresos', 'sin_movimientos_recientes', 'sin_datos'], true))
                                <a href="{{ route('libro-diario.movimientos.index') }}" class="{{ $button }} min-h-9 px-2.5 py-1 text-xs">Revisar movimientos</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <section class="rounded-lg border border-border bg-muted/40 p-4 text-xs text-muted-foreground" aria-label="Cómo se generan los consejos">
        <p class="font-semibold text-foreground">¿Cómo se generan?</p>
        <p class="mt-1">
            Las recomendaciones se calculan automáticamente con tus movimientos confirmados y metas financieras reales:
            margen de ahorro, concentración de salidas, variaciones por categoría, plazos de metas y ritmo de aportes.
            No se usan servicios externos ni datos de otros negocios.
        </p>
    </section>
</div>
