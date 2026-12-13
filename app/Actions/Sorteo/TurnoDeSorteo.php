<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turno para sortear: mientras está vigente nadie más puede sortear ese sorteo, desde ninguna
 * pestaña ni computadora. Cubre la cuenta regresiva y el tiempo de mostrar el resultado.
 * Es uno por sorteo, y no por instancia, porque todas sus instancias comparten la pantalla.
 */
abstract class TurnoDeSorteo extends Action
{
    public const SEGUNDOS = 10;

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
     */
    public static function usar(InstanciaSorteo $instancia, string $turno): bool
    {
        return str_starts_with($turno, self::prefijo($instancia))
            && Cache::get(self::clave($instancia)) === $turno
            && Cache::add("sorteo:turno-usado:{$turno}", true, self::SEGUNDOS * 2);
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
     * Si hay un sorteo en curso en el sorteo: mientras tanto no se eliminan sus diarias.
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
