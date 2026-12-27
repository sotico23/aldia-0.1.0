<?php

namespace App\Enums\LibroDiario;

enum EstadoMeta: string
{
    case EnCurso = 'en_curso';
    case Completada = 'completada';
    case Vencida = 'vencida';

    public function label(): string
    {
        return match ($this) {
            self::EnCurso => 'En curso',
            self::Completada => 'Completada',
            self::Vencida => 'Vencida',
        };
    }
}
