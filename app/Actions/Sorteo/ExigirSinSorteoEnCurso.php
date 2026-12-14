<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use Illuminate\Validation\ValidationException;

/**
 * Rechaza una acción del panel mientras hay un sorteo en curso en el sorteo: desde que se toma el turno
 * (cuenta regresiva) hasta que se muestra el resultado. Un cambio en ese lapso (subir, confirmar o descartar
 * un archivo, cambiar instancias o premios, activar otro sorteo, resetear) haría fallar el sorteo anunciado.
 *
 * Solo consulta el turno: no lo toma ni lo modifica. Se llama dentro de la transacción de la acción, después
 * de sus bloqueos; el sorteo, al realizarse, vuelve a verificar todo con lo bloqueado.
 */
abstract class ExigirSinSorteoEnCurso extends Action
{
    public const SORTEO_EN_CURSO = 'Hay un sorteo en curso: espera a que se muestre el resultado y vuelve a intentarlo.';

    /**
     * @throws ValidationException Si alguno de los sorteos tiene un sorteo en curso.
     */
    public static function execute(int ...$sorteoIds): void
    {
        foreach ($sorteoIds as $sorteoId) {
            if (TurnoDeSorteo::enCurso($sorteoId)) {
                throw ValidationException::withMessages(['error' => [self::SORTEO_EN_CURSO]]);
            }
        }
    }
}
