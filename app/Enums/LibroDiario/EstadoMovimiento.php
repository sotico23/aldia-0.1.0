<?php

namespace App\Enums\LibroDiario;

enum EstadoMovimiento: string
{
    case Confirmado = 'confirmado';
    case Pendiente = 'pendiente';
    case Anulado = 'anulado';

    public function label(): string
    {
        return match ($this) {
            self::Confirmado => 'Confirmado',
            self::Pendiente => 'Pendiente',
            self::Anulado => 'Anulado',
        };
    }
}
