<?php

namespace App\Actions\Sistema;

use App\Actions\Action;
use DateTimeInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * EstadoDeLaCola
 *
 * Cómo está la cola de trabajos (importaciones y armado de listas), para avisar al operador si no se está
 * procesando. Lee las tablas de la cola (jobs y failed_jobs) y la última actividad del worker, que este
 * registra en el caché al tomar y al terminar cada trabajo. Con una cola que no es de base de datos (por
 * ejemplo, sync) no hay nada que medir y devuelve ceros.
 */
abstract class EstadoDeLaCola extends Action
{
    /** Minutos que puede esperar un trabajo disponible antes de considerar demorada la cola. */
    public const MINUTOS_DE_DEMORA = 3;

    /** Clave del caché con el momento (timestamp) en que el worker tomó o terminó un trabajo por última vez. */
    public const CLAVE_DE_ACTIVIDAD = 'cola:ultima-actividad';

    private const SIN_DATOS = ['pendientes' => 0, 'mas_antiguo_desde' => null, 'demorada' => false, 'fallidos_ultimas_24h' => 0];

    /**
     * pendientes: trabajos en la cola que no terminaron (esperando, demorados a propósito o en proceso).
     * mas_antiguo_desde: desde cuándo (ISO-8601) espera el trabajo disponible más antiguo, o null si no hay.
     * Disponible es el que ya se puede tomar y nadie tomó, o que se tomó hace más que retry_after y se puede
     * volver a tomar. demorada: si ese trabajo espera hace más de MINUTOS_DE_DEMORA y la cola no avanza:
     * no hay un trabajo en proceso y el worker no tomó ni terminó ninguno en los últimos MINUTOS_DE_DEMORA.
     * Con un solo worker y una carga grande, los últimos bloques esperan más que eso aunque la cola avance.
     * fallidos_ultimas_24h: trabajos que fallaron en las últimas 24 horas.
     *
     * @return array{pendientes: int, mas_antiguo_desde: ?string, demorada: bool, fallidos_ultimas_24h: int}
     */
    public static function execute(): array
    {
        $cola = config('queue.connections.'.config('queue.default'));

        if (! is_array($cola) || ($cola['driver'] ?? null) !== 'database') {
            return self::SIN_DATOS;
        }

        $base = DB::connection($cola['connection'] ?? null);
        $tabla = $cola['table'] ?? 'jobs';

        if (! $base->getSchemaBuilder()->hasTable($tabla)) {
            return self::SIN_DATOS;
        }

        $ahora = Date::now();
        $segundos = $ahora->getTimestamp();
        $reintentarTrasSegundos = (int) ($cola['retry_after'] ?? 90);

        $masAntiguo = $base->table($tabla)
            ->where('available_at', '<=', $segundos)
            ->where(fn ($query) => $query->whereNull('reserved_at')->orWhere('reserved_at', '<=', $segundos - $reintentarTrasSegundos))
            ->min('available_at');

        $limiteDeDemora = $segundos - self::MINUTOS_DE_DEMORA * 60;
        $esperaDeMas = $masAntiguo !== null && (int) $masAntiguo < $limiteDeDemora;

        return [
            'pendientes' => $base->table($tabla)->count(),
            'mas_antiguo_desde' => $masAntiguo === null ? null : Date::createFromTimestamp((int) $masAntiguo, $ahora->getTimezone())->toIso8601String(),
            'demorada' => $esperaDeMas && ! self::avanza($base, $tabla, $segundos - $reintentarTrasSegundos, $limiteDeDemora),
            'fallidos_ultimas_24h' => self::fallidosUltimas24Horas($ahora->copy()->subDay()),
        ];
    }

    /**
     * La llama RegistrarActividadDeLaCola cuando el worker toma o termina un trabajo. Una falla del caché no
     * interrumpe el trabajo.
     */
    public static function registrarActividad(): void
    {
        rescue(fn () => Cache::put(self::CLAVE_DE_ACTIVIDAD, Date::now()->getTimestamp(), Date::now()->addDay()));
    }

    /**
     * Si la cola avanza: hay un trabajo en proceso (tomado y sin vencer su reserva) o el worker tomó o
     * terminó uno desde el límite dado.
     */
    private static function avanza(Connection $base, string $tabla, int $reservadoDesde, int $actividadDesde): bool
    {
        $ultimaActividad = Cache::get(self::CLAVE_DE_ACTIVIDAD);

        if (is_int($ultimaActividad) && $ultimaActividad >= $actividadDesde) {
            return true;
        }

        return $base->table($tabla)->where('reserved_at', '>', $reservadoDesde)->exists();
    }

    private static function fallidosUltimas24Horas(DateTimeInterface $desde): int
    {
        $fallidos = config('queue.failed');

        if (! is_array($fallidos) || ! in_array($fallidos['driver'] ?? null, ['database', 'database-uuids'], true)) {
            return 0;
        }

        $base = DB::connection($fallidos['database'] ?? null);
        $tabla = $fallidos['table'] ?? 'failed_jobs';

        if (! $base->getSchemaBuilder()->hasTable($tabla)) {
            return 0;
        }

        return $base->table($tabla)->where('failed_at', '>=', $desde)->count();
    }
}
