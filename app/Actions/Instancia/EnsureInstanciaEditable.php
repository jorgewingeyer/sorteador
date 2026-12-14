<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use Illuminate\Validation\ValidationException;

abstract class EnsureInstanciaEditable extends Action
{
    /**
     * Bloquea la instancia hasta el fin de la transacción y verifica que no haya finalizado ni haya un
     * sorteo en curso en su sorteo.
     *
     * @throws ValidationException
     */
    public static function execute(InstanciaSorteo $instancia): void
    {
        $actual = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instancia->id);

        if ($actual->estado === InstanciaStatus::Finalizada) {
            throw ValidationException::withMessages([
                'error' => ['La instancia ya finalizó: no se puede modificar.'],
            ]);
        }

        ExigirSinSorteoEnCurso::execute($actual->sorteo_id);
    }
}
