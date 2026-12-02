<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use Illuminate\Validation\ValidationException;

abstract class EnsureInstanciaEditable extends Action
{
    /**
     * Bloquea la instancia hasta el fin de la transacción y verifica que no haya finalizado.
     *
     * @throws ValidationException
     */
    public static function execute(InstanciaSorteo $instancia): void
    {
        $actual = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instancia->id);

        if ($actual->estado === InstanciaStatus::Finalizada) {
            throw ValidationException::withMessages([
                'posicion' => ['La instancia ya finalizó: sus premios no se pueden modificar.'],
            ]);
        }
    }
}
