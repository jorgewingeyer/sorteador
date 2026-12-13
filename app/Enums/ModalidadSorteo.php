<?php

namespace App\Enums;

/**
 * Modalidad con la que se arman las listas de un sorteo.
 */
enum ModalidadSorteo: string
{
    case Padron = 'padron';
    case Poceada = 'poceada';

    public function label(): string
    {
        return match ($this) {
            self::Padron => 'Padrón CSV',
            self::Poceada => 'Estímulo Poceada',
        };
    }
}
