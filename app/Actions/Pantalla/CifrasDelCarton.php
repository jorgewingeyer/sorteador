<?php

namespace App\Actions\Pantalla;

use App\Actions\Action;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;

abstract class CifrasDelCarton extends Action
{
    private const PREDETERMINADAS = 5;

    private const CIFRAS_DEL_TICKET = 18;

    /**
     * Largo del cartón (18 en Poceada, donde el número es el ticket) más largo de la lista de la instancia o, si está vacía, del padrón del sorteo.
     * La pantalla lo usa para preparar la animación antes del sorteo.
     */
    public static function execute(?Sorteo $sorteo, ?InstanciaSorteo $instancia): int
    {
        if ($sorteo?->esPoceada()) {
            return self::CIFRAS_DEL_TICKET;
        }

        $cifras = $instancia
            ? ParticipanteSorteo::query()->where('instancia_sorteo_id', $instancia->id)->selectRaw('max(length(carton_number)) as cifras')->value('cifras')
            : null;

        if ($cifras === null && $sorteo) {
            $cifras = Inscripto::query()->where('sorteo_id', $sorteo->id)->selectRaw('max(length(carton_number)) as cifras')->value('cifras');
        }

        return $cifras === null ? self::PREDETERMINADAS : (int) $cifras;
    }
}
