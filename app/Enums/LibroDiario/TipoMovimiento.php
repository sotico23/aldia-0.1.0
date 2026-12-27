<?php

namespace App\Enums\LibroDiario;

enum TipoMovimiento: string
{
    case Ingreso = 'ingreso';
    case Egreso = 'egreso';
    case Gasto = 'gasto';
    case Pago = 'pago';

    public function label(): string
    {
        return match ($this) {
            self::Ingreso => 'Ingreso',
            self::Egreso => 'Egreso',
            self::Gasto => 'Gasto',
            self::Pago => 'Pago',
        };
    }

    public function esIngreso(): bool
    {
        return $this === self::Ingreso;
    }

    public function esSalida(): bool
    {
        return $this !== self::Ingreso;
    }

    /**
     * @return list<self>
     */
    public static function salidas(): array
    {
        return [self::Egreso, self::Gasto, self::Pago];
    }
}
