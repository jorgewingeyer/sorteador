<?php

namespace App\Actions\Pantalla;

use App\Actions\Action;
use App\Enums\DisenoPantalla;
use App\Models\AjustesPantalla;
use App\Models\Sorteo;

abstract class DisenoEnPantalla extends Action
{
    /**
     * Diseño que muestra la pantalla: el del sorteo activo si tiene uno; si no, el general.
     */
    public static function execute(?Sorteo $sorteo): DisenoPantalla
    {
        return $sorteo?->diseno ?? AjustesPantalla::actuales()->diseno;
    }
}
