<?php

namespace App\Support\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\PrioridadMeta;
use App\Enums\LibroDiario\TipoMovimiento;
use Illuminate\Validation\Rule;

class ReglasLibroDiario
{
    public const MONTO_MAX = 9_999_999_999_999;

    private const AGRUPACIONES = ['dia', 'semana', 'mes'];

    /**
     * @return array<string, mixed>
     */
    public static function movimiento(bool $parcial = false): array
    {
        return [
            'tipo' => self::campo($parcial, ['required', Rule::enum(TipoMovimiento::class)]),
            'monto' => self::campo($parcial, ['required', 'integer', 'min:1', 'max:'.self::MONTO_MAX]),
            'fecha' => self::campo($parcial, ['required', 'date_format:Y-m-d']),
            'categoria' => self::campo($parcial, ['required', 'string', 'max:100']),
            'metodo_pago' => ['nullable', 'string', 'max:80'],
            'referencia' => ['nullable', 'string', 'max:120'],
            'nota' => ['nullable', 'string', 'max:1000'],
            'estado' => self::campo($parcial, ['required', Rule::enum(EstadoMovimiento::class)]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function meta(bool $parcial = false): array
    {
        return [
            'nombre' => self::campo($parcial, ['required', 'string', 'max:150']),
            'monto_objetivo' => self::campo($parcial, ['required', 'integer', 'min:1', 'max:'.self::MONTO_MAX]),
            'fecha_limite' => self::campo($parcial, ['required', 'date_format:Y-m-d']),
            'prioridad' => self::campo($parcial, ['required', Rule::enum(PrioridadMeta::class)]),
            'categoria' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function aporte(): array
    {
        return [
            'movimiento_id' => ['nullable', 'integer', 'min:1'],
            'monto' => ['nullable', 'required_without:movimiento_id', 'integer', 'min:1', 'max:'.self::MONTO_MAX],
            'fecha' => ['nullable', 'required_without:movimiento_id', 'date_format:Y-m-d'],
            'nota' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filtrosMovimientos(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'tipo' => ['nullable', Rule::enum(TipoMovimiento::class)],
            'estado' => ['nullable', Rule::enum(EstadoMovimiento::class)],
            'categoria' => ['nullable', 'string', 'max:100'],
            'metodo_pago' => ['nullable', 'string', 'max:80'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function filtrosMetas(): array
    {
        return [
            'estado' => ['nullable', 'string', 'in:en_curso,completada,vencida'],
            'prioridad' => ['nullable', Rule::enum(PrioridadMeta::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function graficos(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'agrupacion' => ['nullable', Rule::in(self::AGRUPACIONES)],
        ];
    }

    /**
     * @param  list<mixed>  $reglas
     * @return list<mixed>
     */
    private static function campo(bool $parcial, array $reglas): array
    {
        return $parcial ? ['sometimes', ...$reglas] : $reglas;
    }
}
