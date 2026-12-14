<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turno para sortear: mientras está vigente nadie más puede sortear ese sorteo, desde ninguna
 * pestaña ni computadora. Cubre la cuenta regresiva, el sorteo y el tiempo de mostrar el resultado.
 * Es uno por sorteo, y no por instancia, porque todas sus instancias comparten la pantalla.
 *
 * Vigencia: SEGUNDOS desde que se toma (la cuenta regresiva). Al usarlo se extiende a
 * SEGUNDOS_DE_EJECUCION, para que un sorteo largo (una final de muchos tickets) no lo pierda mientras
 * se realiza; al terminar, queda SEGUNDOS_DE_PRESENTACION más para mostrar el resultado, o se libera si
 * el sorteo no se realizó.
 */
abstract class TurnoDeSorteo extends Action
{
    public const SEGUNDOS = 10;

    /** Tope de lo que puede durar el sorteo una vez usado el turno. */
    public const SEGUNDOS_DE_EJECUCION = 120;

    /** Lo que el turno sigue tomado después de mostrar el resultado. */
    public const SEGUNDOS_DE_PRESENTACION = 5;

    /**
     * Toma el turno para sortear la instancia, o devuelve null si hay un sorteo en curso.
     */
    public static function tomar(InstanciaSorteo $instancia): ?string
    {
        $turno = self::prefijo($instancia).Str::random(40);

        return Cache::add(self::clave($instancia), $turno, self::SEGUNDOS) ? $turno : null;
    }

    /**
     * Gasta el turno. Devuelve false si venció, es de otra instancia o ya se usó: cada turno sirve para un solo sorteo.
     *
     * Si es válido, extiende su vigencia a SEGUNDOS_DE_EJECUCION: mientras el sorteo se realiza nadie más
     * puede iniciar otro, aunque tarde más que la cuenta regresiva. Se extiende acá, recién validado, y no
     * después de sortear: si ya hubiera vencido y otro lo hubiera tomado, extenderlo pisaría ese turno.
     */
    public static function usar(InstanciaSorteo $instancia, string $turno): bool
    {
        $valido = str_starts_with($turno, self::prefijo($instancia))
            && Cache::get(self::clave($instancia)) === $turno
            && Cache::add("sorteo:turno-usado:{$turno}", true, self::SEGUNDOS_DE_EJECUCION * 2);

        if ($valido) {
            Cache::put(self::clave($instancia), $turno, self::SEGUNDOS_DE_EJECUCION);
        }

        return $valido;
    }

    /**
     * El sorteo se realizó y su resultado ya se anunció: el turno queda SEGUNDOS_DE_PRESENTACION más,
     * para que no empiece otro sorteo mientras las pantallas muestran al ganador.
     */
    public static function terminar(InstanciaSorteo $instancia, string $turno): void
    {
        if (Cache::get(self::clave($instancia)) === $turno) {
            Cache::put(self::clave($instancia), $turno, self::SEGUNDOS_DE_PRESENTACION);
        }
    }

    /**
     * Libera el turno antes de que venza, cuando el sorteo no llegó a realizarse.
     */
    public static function liberar(InstanciaSorteo $instancia, string $turno): void
    {
        if (Cache::get(self::clave($instancia)) === $turno) {
            Cache::forget(self::clave($instancia));
        }
    }

    /**
     * Si hay un sorteo en curso en el sorteo: mientras tanto el panel no cambia lo que el sorteo usa
     * (ExigirSinSorteoEnCurso).
     */
    public static function enCurso(int $sorteoId): bool
    {
        return Cache::has(self::claveDelSorteo($sorteoId));
    }

    private static function prefijo(InstanciaSorteo $instancia): string
    {
        return "{$instancia->id}.";
    }

    private static function clave(InstanciaSorteo $instancia): string
    {
        return self::claveDelSorteo($instancia->sorteo_id);
    }

    private static function claveDelSorteo(int $sorteoId): string
    {
        return "sorteo:turno:{$sorteoId}";
    }
}
