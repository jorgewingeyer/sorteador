<?php

namespace App\Actions\Participantes;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use RuntimeException;

class EnsureLatestImportCompleted extends Action
{
    /**
     * Devuelve la última importación del sorteo, o null si nunca se importó un padrón.
     *
     * @throws RuntimeException Si la última importación no terminó de cargarse.
     */
    public static function execute(int $sorteoId): ?ImportLog
    {
        $latestImport = ImportLog::where('sorteo_id', $sorteoId)
            ->orderByDesc('id')
            ->first();

        if ($latestImport === null || $latestImport->status === ImportStatus::Completada) {
            return $latestImport;
        }

        throw new RuntimeException(
            $latestImport->status === ImportStatus::Procesando
                ? "La última importación ({$latestImport->file_name}) todavía se está procesando. Espere a que termine."
                : "La última importación ({$latestImport->file_name}) quedó incompleta. Vuelva a importar el CSV completo."
        );
    }
}
