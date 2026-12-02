<?php

namespace App\Actions\Participantes;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

abstract class PrepararListas extends Action
{
    /**
     * Prepara la lista de las instancias pendientes del sorteo con su último padrón, igual que
     * "Limpiar y cargar participantes".
     *
     * No toca las que ya tienen ganadores ni las que ya están al día. Si una falla, sigue con las demás.
     *
     * @return int Cantidad de listas preparadas
     */
    public static function execute(int $sorteoId): int
    {
        $ultimoImport = ImportLog::where('sorteo_id', $sorteoId)->latest('id')->first();

        if ($ultimoImport?->status !== ImportStatus::Completada) {
            return 0;
        }

        return InstanciaSorteo::where('sorteo_id', $sorteoId)
            ->where('estado', InstanciaStatus::Pendiente)
            ->orderBy('id')
            ->pluck('id')
            ->filter(fn (int $instanciaId): bool => self::preparar($instanciaId, $ultimoImport->id))
            ->count();
    }

    private static function preparar(int $instanciaId, int $importLogId): bool
    {
        try {
            return DB::transaction(function () use ($instanciaId, $importLogId): bool {
                $instancia = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instanciaId);

                if ($instancia->import_log_id === $importLogId || $instancia->ganadores()->exists()) {
                    return false;
                }

                CleanParticipantesAction::execute($instanciaId);

                return true;
            });
        } catch (Throwable $e) {
            Log::error("No se pudo preparar la lista de la instancia {$instanciaId}", ['message' => $e->getMessage()]);

            return false;
        }
    }
}
