<?php

namespace App\Actions\Sistema;

use App\Actions\Action;
use DateTimeInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * EstadoDeLaCola
 *
 * Cómo está la cola de trabajos (importaciones y armado de listas), para avisar al operador si no se está
 * procesando. Solo lee las tablas de la cola (jobs y failed_jobs). Con una cola que no es de base de datos
 * (por ejemplo, sync) no hay nada que medir y devuelve ceros.
 */
abstract class EstadoDeLaCola extends Action
{
    /** Minutos que puede esperar un trabajo disponible antes de considerar demorada la cola. */
    public const MINUTOS_DE_DEMORA = 3;

    private const SIN_DATOS = ['pendientes' => 0, 'mas_antiguo_desde' => null, 'demorada' => false, 'fallidos_ultimas_24h' => 0];

    /**
     * pendientes: trabajos en la cola que no terminaron (esperando, demorados a propósito o en proceso).
     * mas_antiguo_desde: desde cuándo (ISO-8601) espera el trabajo disponible más antiguo, o null si no hay.
     * Disponible es el que ya se puede tomar y nadie tomó, o que se tomó hace más que retry_after y se puede
     * volver a tomar. demorada: si ese trabajo espera hace más de MINUTOS_DE_DEMORA.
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

        return [
            'pendientes' => $base->table($tabla)->count(),
            'mas_antiguo_desde' => $masAntiguo === null ? null : Date::createFromTimestamp((int) $masAntiguo, $ahora->getTimezone())->toIso8601String(),
            'demorada' => $masAntiguo !== null && $segundos - (int) $masAntiguo > self::MINUTOS_DE_DEMORA * 60,
            'fallidos_ultimas_24h' => self::fallidosUltimas24Horas($ahora->copy()->subDay()),
        ];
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
