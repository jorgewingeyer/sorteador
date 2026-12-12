<?php

namespace App\Enums;

/**
 * Tipo de instancia de un sorteo de modalidad Poceada.
 */
enum TipoInstancia: string
{
    case Diaria = 'diaria';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Diaria => 'Diaria',
            self::Final => 'Final',
        };
    }
}
