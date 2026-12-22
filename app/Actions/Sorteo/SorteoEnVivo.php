<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\Cache;

/**
 * Estado del sorteo en curso que siguen las pantallas, estén en la computadora que estén.
 * Solo contiene lo que se ve en pantalla: ni el turno ni datos personales.
 */
abstract class SorteoEnVivo extends Action
{
    private const SEGUNDOS_DISPONIBLE = 120;

    /**
     * Identificador público del sorteo en curso. Se deriva del turno sin revelarlo.
     */
    public static function id(string $turno): string
    {
        return substr(hash('sha256', $turno), 0, 16);
    }

    /**
     * Anuncia el inicio: las pantallas empiezan la cuenta regresiva.
     */
    public static function iniciar(InstanciaSorteo $instancia, string $turno): void
    {
        self::guardar($instancia->sorteo_id, [
            'id' => self::id($turno),
            'instancia_sorteo_id' => $instancia->id,
            'instancia_nombre' => $instancia->nombre,
            'inicio_ms' => now()->getTimestampMs(),
            'ganador' => null,
            'cancelado' => false,
        ]);
    }

    /**
     * Anuncia el resultado.
     *
     * @param  array<string, mixed>  $resultado  Respuesta de ExecuteSorteoAction
     */
    public static function mostrar(InstanciaSorteo $instancia, string $turno, array $resultado): void
    {
        self::cambiar($instancia, $turno, [
            'ganador' => [
                ...array_intersect_key($resultado, array_flip([
                    'carton_number', 'premio', 'posicion_sorteo', 'total_ganadores', 'timestamp',
                ])),
                ...self::datosDeModalidad($instancia, $resultado),
            ],
        ]);
    }

    /**
     * Lo que la pantalla necesita para nombrar al ganador según la modalidad: la de las pantallas
     * que siguen el sorteo y la de la que lo realiza salen de acá.
     *
     * @param  array<string, mixed>  $resultado  Respuesta de ExecuteSorteoAction
     * @return array{modalidad: string, punto_venta: string|null, localidad: string|null}
     */
    public static function datosDeModalidad(InstanciaSorteo $instancia, array $resultado): array
    {
        $ticket = $instancia->sorteo->esPoceada() ? ($resultado['ganadores'][0]->ticketPoceada ?? null) : null;

        return [
            'modalidad' => $instancia->sorteo->modalidad->value,
            'punto_venta' => $ticket?->puntoDeVenta(),
            'localidad' => $ticket?->localidad,
        ];
    }

    /**
     * Anuncia que el sorteo no se realizó: las pantallas vuelven al inicio.
     */
    public static function cancelar(InstanciaSorteo $instancia, string $turno): void
    {
        self::cambiar($instancia, $turno, ['cancelado' => true]);
    }

    /**
     * El nombre de la instancia es el de la que se está sorteando, que puede no ser la próxima pendiente
     * que la pantalla muestra en reposo.
     *
     * @return array{id: string, instancia_sorteo_id: int, instancia_nombre: string|null, transcurrido_ms: int, segundos: int, ganador: array<string, mixed>|null, cancelado: bool}|null
     */
    public static function estado(int $sorteoId): ?array
    {
        $enVivo = Cache::get(self::clave($sorteoId));

        if ($enVivo === null) {
            return null;
        }

        return [
            'id' => $enVivo['id'],
            'instancia_sorteo_id' => $enVivo['instancia_sorteo_id'],
            'instancia_nombre' => $enVivo['instancia_nombre'] ?? null,
            'transcurrido_ms' => (int) (now()->getTimestampMs() - $enVivo['inicio_ms']),
            'segundos' => TurnoDeSorteo::SEGUNDOS,
            'ganador' => $enVivo['ganador'],
            'cancelado' => $enVivo['cancelado'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private static function cambiar(InstanciaSorteo $instancia, string $turno, array $cambios): void
    {
        $enVivo = Cache::get(self::clave($instancia->sorteo_id));

        if (($enVivo['id'] ?? null) === self::id($turno)) {
            self::guardar($instancia->sorteo_id, [...$enVivo, ...$cambios]);
        }
    }

    /**
     * @param  array<string, mixed>  $enVivo
     */
    private static function guardar(int $sorteoId, array $enVivo): void
    {
        Cache::put(self::clave($sorteoId), $enVivo, self::SEGUNDOS_DISPONIBLE);
    }

    private static function clave(int $sorteoId): string
    {
        return "sorteo:en-vivo:{$sorteoId}";
    }
}
