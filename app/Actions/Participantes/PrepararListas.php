<?php

namespace App\Actions\Participantes;

use App\Actions\Action;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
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
     * Sin instancias pendientes no hay nada que preparar. En un sorteo Poceada arma las listas con los
     * tickets confirmados (ArmarListaPoceada::pendientes); $instanciaId solo se usa ahí, para armar esa instancia.
     *
     * @return int Cantidad de listas preparadas
     */
    public static function execute(int $sorteoId, ?int $instanciaId = null): int
    {
        $pendientes = InstanciaSorteo::where('sorteo_id', $sorteoId)
            ->where('estado', InstanciaStatus::Pendiente)
            ->orderBy('id')
            ->pluck('id');

        if ($pendientes->isEmpty()) {
            return 0;
        }

        if (Sorteo::find($sorteoId)?->esPoceada()) {
            return ArmarListaPoceada::pendientes($sorteoId, $instanciaId);
        }

        $ultimoImport = ImportLog::where('sorteo_id', $sorteoId)->latest('id')->first();

        if ($ultimoImport?->status !== ImportStatus::Completada) {
            return 0;
        }

        return $pendientes
            ->filter(fn (int $pendienteId): bool => self::preparar($pendienteId, $ultimoImport->id))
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
