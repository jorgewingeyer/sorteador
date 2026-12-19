<?php

namespace App\Enums;

/**
 * Diseños del extracto de ganadores de Estímulo Poceada. Solo cambian la presentación.
 */
enum DisenoExtracto: string
{
    case Clasico = 'clasico';
    case Navidad = 'navidad';

    /**
     * Vista con la que se arma el PDF.
     */
    public function vista(): string
    {
        return match ($this) {
            self::Clasico => 'pdf.extracto-poceada',
            self::Navidad => 'pdf.extracto-poceada-navidad',
        };
    }
}
