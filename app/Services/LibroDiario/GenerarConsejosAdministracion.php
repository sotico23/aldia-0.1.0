<?php

namespace App\Services\LibroDiario;

use App\Enums\LibroDiario\EstadoMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class GenerarConsejosAdministracion
{
    private const LIMITE_CONSEJOS = 8;

    private const VENTANA_DIAS = 30;

    public function __construct(
        private readonly ResumenMovimientosService $resumenMovimientos,
        private readonly ReporteLibroDiarioService $reporte,
        private readonly CalcularProgresoMeta $progresoMeta,
    ) {}

    /**
     * Genera recomendaciones deterministas a partir de los movimientos y
     * metas reales del tenant, comparando los últimos 30 días con los 30
     * anteriores.
     *
     * @return array{
     *     periodo: array{desde: string, hasta: string},
     *     comparacion: array{desde: string, hasta: string},
     *     resumen: array<string, int>,
     *     resumen_anterior: array<string, int>,
     *     consejos: list<array<string, mixed>>
     * }
     */
    public function generar(int $ownerId, ?CarbonInterface $hoy = null): array
    {
        $fechaHoy = $hoy !== null
            ? CarbonImmutable::instance($hoy)->startOfDay()
            : CarbonImmutable::now()->startOfDay();
        $desde = $fechaHoy->subDays(self::VENTANA_DIAS - 1);
        $anteriorHasta = $desde->subDay();
        $anteriorDesde = $anteriorHasta->subDays(self::VENTANA_DIAS - 1);

        $resumenActual = $this->resumenMovimientos->resumen($ownerId, [
            'desde' => $desde->toDateString(),
            'hasta' => $fechaHoy->toDateString(),
        ]);
        $resumenAnterior = $this->resumenMovimientos->resumen($ownerId, [
            'desde' => $anteriorDesde->toDateString(),
            'hasta' => $anteriorHasta->toDateString(),
        ]);

        $totalMovimientos = MovimientoFinanciero::query()->where('owner_id', $ownerId)->count();
        $metas = MetaFinanciera::query()
            ->where('owner_id', $ownerId)
            ->with('aportes')
            ->orderBy('fecha_limite')
            ->get();

        $consejos = [];

        if ($totalMovimientos === 0) {
            $consejos[] = $this->consejo(
                clave: 'sin_datos',
                tipo: 'informacion',
                prioridad: 'alta',
                titulo: 'Comienza tu libro diario',
                mensaje: 'Aún no hay movimientos registrados. Registra tus ingresos y gastos para obtener recomendaciones basadas en tus finanzas reales.',
                accion: 'Registra tu primer movimiento en la sección Movimientos.',
                datos: ['movimientos' => 0, 'metas' => $metas->count()],
            );
        } elseif ($resumenActual['cantidad'] === 0) {
            $consejos[] = $this->consejo(
                clave: 'sin_movimientos_recientes',
                tipo: 'informacion',
                prioridad: 'baja',
                titulo: 'Sin movimientos en los últimos 30 días',
                mensaje: 'No se registran movimientos confirmados en el período reciente, por lo que el análisis puede estar incompleto.',
                accion: 'Registra los movimientos del último mes para actualizar el análisis.',
                datos: ['movimientos_periodo' => 0],
            );
        }

        if ($resumenActual['ingresos'] === 0 && $resumenActual['salidas_totales'] > 0) {
            $consejos[] = $this->consejo(
                clave: 'sin_ingresos',
                tipo: 'alerta',
                prioridad: 'alta',
                titulo: 'No hay ingresos registrados en el período',
                mensaje: 'Registraste salidas por '.$this->formatearMonto($resumenActual['salidas_totales']).' sin ingresos asociados en los últimos 30 días.',
                accion: 'Verifica si faltan registrar ingresos o si el período refleja una caída real de ventas.',
                datos: [
                    'ingresos' => $resumenActual['ingresos'],
                    'salidas_totales' => $resumenActual['salidas_totales'],
                ],
            );
        }

        if ($resumenActual['saldo_neto'] < 0) {
            $consejos[] = $this->consejo(
                clave: 'flujo_negativo',
                tipo: 'alerta',
                prioridad: 'alta',
                titulo: 'Tus salidas superan a tus ingresos',
                mensaje: 'En los últimos 30 días el flujo neto fue negativo en '.$this->formatearMonto(abs($resumenActual['saldo_neto'])).'.',
                accion: 'Revisa las categorías con mayores salidas y ajusta gastos o pagos no esenciales.',
                datos: [
                    'ingresos' => $resumenActual['ingresos'],
                    'salidas_totales' => $resumenActual['salidas_totales'],
                    'saldo_neto' => $resumenActual['saldo_neto'],
                ],
            );
        }

        if ($resumenActual['ingresos'] > 0 && $resumenActual['saldo_neto'] >= 0) {
            $tasaAhorro = round(($resumenActual['saldo_neto'] / $resumenActual['ingresos']) * 100, 1);

            if ($tasaAhorro < 10) {
                $consejos[] = $this->consejo(
                    clave: 'tasa_ahorro_baja',
                    tipo: 'recomendacion',
                    prioridad: 'media',
                    titulo: 'Tu margen de ahorro es bajo',
                    mensaje: 'Tu flujo neto representa solo un '.$this->formatearPorcentaje($tasaAhorro).' de tus ingresos recientes.',
                    accion: 'Busca reducir al menos un 10% de tus gastos variables para mejorar tu margen.',
                    datos: [
                        'tasa_ahorro_porcentaje' => $tasaAhorro,
                        'saldo_neto' => $resumenActual['saldo_neto'],
                        'ingresos' => $resumenActual['ingresos'],
                    ],
                );
            } elseif ($tasaAhorro >= 20) {
                $consejos[] = $this->consejo(
                    clave: 'tasa_ahorro_saludable',
                    tipo: 'logro',
                    prioridad: 'media',
                    titulo: 'Tasa de ahorro saludable',
                    mensaje: 'Tu flujo neto equivale a un '.$this->formatearPorcentaje($tasaAhorro).' de los ingresos de los últimos 30 días.',
                    accion: 'Considera destinar parte de ese excedente a tus metas financieras.',
                    datos: [
                        'tasa_ahorro_porcentaje' => $tasaAhorro,
                        'saldo_neto' => $resumenActual['saldo_neto'],
                        'ingresos' => $resumenActual['ingresos'],
                    ],
                );
            }
        }

        $desgloseActual = $this->reporte->desgloseCategorias($ownerId, $desde, $fechaHoy);
        $desgloseAnterior = $this->reporte->desgloseCategorias($ownerId, $anteriorDesde, $anteriorHasta);

        if ($desgloseActual['total'] > 0 && ($desgloseActual['items'][0]['porcentaje'] ?? 0) >= 40) {
            $top = $desgloseActual['items'][0];
            $consejos[] = $this->consejo(
                clave: 'categoria_concentrada',
                tipo: 'recomendacion',
                prioridad: 'media',
                titulo: 'Tus salidas se concentran en una categoría',
                mensaje: 'La categoría «'.$top['categoria'].'» representa un '.$this->formatearPorcentaje((float) $top['porcentaje']).' de tus salidas recientes.',
                accion: 'Revisa si puedes diversificar, negociar o reducir los costos de esta categoría.',
                categoria: $top['categoria'],
                datos: [
                    'categoria' => $top['categoria'],
                    'monto' => $top['monto'],
                    'porcentaje' => $top['porcentaje'],
                    'total_salidas' => $desgloseActual['total'],
                ],
            );
        }

        $anteriorPorCategoria = collect($desgloseAnterior['items'])->keyBy('categoria');
        $mayorAlza = null;

        foreach ($desgloseActual['items'] as $item) {
            $anterior = $anteriorPorCategoria->get($item['categoria']);

            if (! $anterior || $anterior['monto'] <= 0) {
                continue;
            }

            $diferencia = $item['monto'] - $anterior['monto'];

            if ($diferencia > 0 && $item['monto'] > $anterior['monto'] * 1.3) {
                $variacion = round(($diferencia / $anterior['monto']) * 100, 1);

                if ($mayorAlza === null || $diferencia > $mayorAlza['diferencia']) {
                    $mayorAlza = [
                        'categoria' => $item['categoria'],
                        'actual' => $item['monto'],
                        'anterior' => $anterior['monto'],
                        'diferencia' => $diferencia,
                        'variacion_porcentaje' => $variacion,
                    ];
                }
            }
        }

        if ($mayorAlza !== null) {
            $consejos[] = $this->consejo(
                clave: 'categoria_al_alza',
                tipo: 'alerta',
                prioridad: 'media',
                titulo: 'Aumento en la categoría «'.$mayorAlza['categoria'].'»',
                mensaje: 'Las salidas de «'.$mayorAlza['categoria'].'» subieron un '.$this->formatearPorcentaje($mayorAlza['variacion_porcentaje']).' respecto a los 30 días anteriores.',
                accion: 'Revisa los movimientos de esta categoría para detectar cobros o compras inusuales.',
                categoria: $mayorAlza['categoria'],
                datos: [
                    'categoria' => $mayorAlza['categoria'],
                    'monto_actual' => $mayorAlza['actual'],
                    'monto_anterior' => $mayorAlza['anterior'],
                    'diferencia' => $mayorAlza['diferencia'],
                    'variacion_porcentaje' => $mayorAlza['variacion_porcentaje'],
                ],
            );
        }

        if ($metas->isEmpty() && $totalMovimientos > 0) {
            $consejos[] = $this->consejo(
                clave: 'sin_metas',
                tipo: 'recomendacion',
                prioridad: 'media',
                titulo: 'Define metas financieras',
                mensaje: 'Todavía no tienes metas registradas. Fijar objetivos concretos facilita priorizar el uso de tu excedente.',
                accion: 'Crea tu primera meta financiera con monto objetivo y fecha límite.',
                datos: ['metas' => 0],
            );
        }

        $brechaMensual = 0;

        foreach ($metas as $meta) {
            $progreso = $this->progresoMeta->calcular($meta, $fechaHoy);

            if ($progreso['estado'] === EstadoMeta::Vencida) {
                $consejos[] = $this->consejo(
                    clave: 'meta_vencida_'.$meta->id,
                    tipo: 'alerta',
                    prioridad: 'alta',
                    titulo: 'Meta vencida: «'.$meta->nombre.'»',
                    mensaje: 'La meta superó su fecha límite del '.$meta->fecha_limite->format('d/m/Y').' y aún faltan '.$this->formatearMonto($progreso['monto_restante']).'.',
                    accion: 'Actualiza la fecha límite o registra un aporte para reactivarla.',
                    metaId: (int) $meta->id,
                    datos: [
                        'meta_id' => (int) $meta->id,
                        'monto_restante' => $progreso['monto_restante'],
                        'dias_restantes' => $progreso['dias_restantes'],
                        'porcentaje_avance' => $progreso['porcentaje_avance'],
                    ],
                );

                continue;
            }

            if ($progreso['estado'] === EstadoMeta::Completada) {
                $consejos[] = $this->consejo(
                    clave: 'meta_completada_'.$meta->id,
                    tipo: 'logro',
                    prioridad: 'media',
                    titulo: 'Meta completada: «'.$meta->nombre.'»',
                    mensaje: 'Alcanzaste el objetivo de '.$this->formatearMonto($progreso['monto_objetivo']).'.',
                    accion: 'Puedes archivar la meta o definir una nueva para continuar avanzando.',
                    metaId: (int) $meta->id,
                    datos: [
                        'meta_id' => (int) $meta->id,
                        'monto_objetivo' => $progreso['monto_objetivo'],
                        'monto_aportado' => $progreso['monto_aportado'],
                    ],
                );

                continue;
            }

            if ($progreso['porcentaje_avance'] >= 80) {
                $consejos[] = $this->consejo(
                    clave: 'meta_cerca_'.$meta->id,
                    tipo: 'recomendacion',
                    prioridad: 'media',
                    titulo: 'Estás cerca de completar «'.$meta->nombre.'»',
                    mensaje: 'Has avanzado un '.$this->formatearPorcentaje($progreso['porcentaje_avance']).' y solo faltan '.$this->formatearMonto($progreso['monto_restante']).'.',
                    accion: 'Registra un aporte adicional para cerrar la meta.',
                    metaId: (int) $meta->id,
                    datos: [
                        'meta_id' => (int) $meta->id,
                        'monto_restante' => $progreso['monto_restante'],
                        'porcentaje_avance' => $progreso['porcentaje_avance'],
                    ],
                );
            }

            $ultimoAporte = $meta->aportes->max('fecha');
            $sinAportesRecientes = ($ultimoAporte === null
                    && $meta->created_at !== null
                    && $meta->created_at->lt($fechaHoy->subDays(7)))
                || ($ultimoAporte !== null
                    && CarbonImmutable::instance($ultimoAporte)->lt($fechaHoy->subDays(30)));

            if ($sinAportesRecientes) {
                $consejos[] = $this->consejo(
                    clave: 'meta_estancada_'.$meta->id,
                    tipo: 'recomendacion',
                    prioridad: 'media',
                    titulo: 'Meta sin aportes recientes: «'.$meta->nombre.'»',
                    mensaje: 'No se registran aportes en los últimos 30 días y aún faltan '.$this->formatearMonto($progreso['monto_restante']).'.',
                    accion: 'Programa un aporte periódico para mantener el avance hacia la meta.',
                    metaId: (int) $meta->id,
                    datos: [
                        'meta_id' => (int) $meta->id,
                        'monto_restante' => $progreso['monto_restante'],
                        'porcentaje_avance' => $progreso['porcentaje_avance'],
                    ],
                );
            }

            if ($progreso['ritmo_sugerido'] !== null) {
                $brechaMensual += $progreso['ritmo_sugerido']['mensual'];
            }
        }

        if ($brechaMensual > 0 && $resumenActual['saldo_neto'] < $brechaMensual) {
            $consejos[] = $this->consejo(
                clave: 'brecha_metas',
                tipo: 'recomendacion',
                prioridad: 'media',
                titulo: 'Tus metas requieren más flujo del disponible',
                mensaje: 'Para cumplir tus metas en plazo necesitas aproximadamente '.$this->formatearMonto($brechaMensual).' mensuales, mientras tu flujo neto reciente es '.$this->formatearMonto($resumenActual['saldo_neto']).'.',
                accion: 'Ajusta los plazos de tus metas o aumenta tu capacidad de ahorro mensual.',
                datos: [
                    'ritmo_mensual_requerido' => $brechaMensual,
                    'saldo_neto_reciente' => $resumenActual['saldo_neto'],
                ],
            );
        }

        $consejos = $this->ordenarYLimitar($consejos);

        return [
            'periodo' => [
                'desde' => $desde->toDateString(),
                'hasta' => $fechaHoy->toDateString(),
            ],
            'comparacion' => [
                'desde' => $anteriorDesde->toDateString(),
                'hasta' => $anteriorHasta->toDateString(),
            ],
            'resumen' => $resumenActual,
            'resumen_anterior' => $resumenAnterior,
            'consejos' => $consejos,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function consejo(
        string $clave,
        string $tipo,
        string $prioridad,
        string $titulo,
        string $mensaje,
        string $accion,
        ?string $categoria = null,
        ?int $metaId = null,
        array $datos = [],
    ): array {
        return [
            'clave' => $clave,
            'tipo' => $tipo,
            'prioridad' => $prioridad,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'accion_sugerida' => $accion,
            'meta_id' => $metaId,
            'categoria' => $categoria,
            'datos' => $datos,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $consejos
     * @return list<array<string, mixed>>
     */
    private function ordenarYLimitar(array $consejos): array
    {
        $pesoPrioridad = ['alta' => 3, 'media' => 2, 'baja' => 1];
        $pesoTipo = ['alerta' => 4, 'recomendacion' => 3, 'logro' => 2, 'informacion' => 1];

        usort($consejos, function (array $a, array $b) use ($pesoPrioridad, $pesoTipo): int {
            $prioridad = ($pesoPrioridad[$b['prioridad']] ?? 0) <=> ($pesoPrioridad[$a['prioridad']] ?? 0);

            if ($prioridad !== 0) {
                return $prioridad;
            }

            $tipo = ($pesoTipo[$b['tipo']] ?? 0) <=> ($pesoTipo[$a['tipo']] ?? 0);

            if ($tipo !== 0) {
                return $tipo;
            }

            return strcmp((string) $a['clave'], (string) $b['clave']);
        });

        return array_values(array_slice($consejos, 0, self::LIMITE_CONSEJOS));
    }

    private function formatearMonto(int $monto): string
    {
        $signo = $monto < 0 ? '-' : '';

        return $signo.'$'.number_format(abs($monto), 0, ',', '.');
    }

    private function formatearPorcentaje(float $porcentaje): string
    {
        $texto = rtrim(rtrim(number_format($porcentaje, 1, ',', '.'), '0'), ',');

        return $texto.'%';
    }
}
