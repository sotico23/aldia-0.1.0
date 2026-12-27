<?php

namespace App\Enums\LibroDiario;

enum PrioridadMeta: string
{
    case Baja = 'baja';
    case Media = 'media';
    case Alta = 'alta';

    public function label(): string
    {
        return match ($this) {
            self::Baja => 'Baja',
            self::Media => 'Media',
            self::Alta => 'Alta',
        };
    }

    public function weight(): int
    {
        return match ($this) {
            self::Alta => 3,
            self::Media => 2,
            self::Baja => 1,
        };
    }
}
