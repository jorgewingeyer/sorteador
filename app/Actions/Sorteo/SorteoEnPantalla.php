<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;

abstract class SorteoEnPantalla extends Action
{
    /**
     * Sorteo activo y su próxima instancia pendiente: lo que muestra la pantalla del sorteo.
     *
     * @return array{sorteo: Sorteo|null, instancia: InstanciaSorteo|null}
     */
    public static function execute(): array
    {
        $sorteo = Sorteo::where('is_active', true)->orderByDesc('id')->first();

        $instancia = $sorteo?->instancias()
            ->where('estado', '!=', InstanciaStatus::Finalizada)
            ->orderBy('fecha_ejecucion', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        return ['sorteo' => $sorteo, 'instancia' => $instancia];
    }
}
