<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turno para sortear una instancia: mientras está vigente nadie más puede sortearla, desde
 * ninguna pestaña ni computadora. Cubre la cuenta regresiva y el tiempo de mostrar el resultado.
 */
abstract class TurnoDeSorteo extends Action
{
    public const SEGUNDOS = 10;

    /**
     * Toma el turno de la instancia, o devuelve null si hay un sorteo en curso.
     */
    public static function tomar(int $instanciaSorteoId): ?string
    {
        $turno = Str::random(40);

        return Cache::add(self::clave($instanciaSorteoId), $turno, self::SEGUNDOS) ? $turno : null;
    }

    /**
     * Gasta el turno. Devuelve false si venció, es de otro sorteo o ya se usó: cada turno sirve para un solo sorteo.
     */
    public static function usar(int $instanciaSorteoId, string $turno): bool
    {
        return Cache::get(self::clave($instanciaSorteoId)) === $turno
            && Cache::add("sorteo:turno-usado:{$turno}", true, self::SEGUNDOS * 2);
    }

    /**
     * Libera el turno antes de que venza, cuando el sorteo no llegó a realizarse.
     */
    public static function liberar(int $instanciaSorteoId, string $turno): void
    {
        if (Cache::get(self::clave($instanciaSorteoId)) === $turno) {
            Cache::forget(self::clave($instanciaSorteoId));
        }
    }

    private static function clave(int $instanciaSorteoId): string
    {
        return "sorteo:turno:{$instanciaSorteoId}";
    }
}
