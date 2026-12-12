<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DescartarImportacionPoceada
 *
 * Descarta una carga de Poceada: borra sus tickets y conserva el registro de la carga. Si la carga
 * ya estaba confirmada, invalida las listas que dependían de ella y despacha el armado de listas.
 */
abstract class DescartarImportacionPoceada extends Action
{
    public static function motivoParaNoDescartar(ImportLog $import): ?string
    {
        if ($import->status === ImportStatus::Descartada) {
            return 'Este archivo ya fue descartado.';
        }

        if ($import->status !== ImportStatus::Completada) {
            return null;
        }

        $fechas = array_keys($import->resumen['por_fecha'] ?? []);

        $diaria = InstanciaSorteo::query()
            ->where('sorteo_id', $import->sorteo_id)
            ->where('tipo', TipoInstancia::Diaria)
            ->where(fn ($porFecha) => ConfirmarImportacionPoceada::conFechaDeVentaEn($porFecha, $fechas))
            ->whereHas('ganadores')
            ->orderBy('fecha_venta')
            ->first();

        if ($diaria !== null) {
            return "No se puede descartar: la diaria del {$diaria->fecha_venta->format('d/m/Y')} ya tiene ganadores.";
        }

        if (ConfirmarImportacionPoceada::finalConGanadores($import->sorteo_id)) {
            return 'No se puede descartar: la final ya tiene ganadores.';
        }

        return null;
    }

    /**
     * @throws ValidationException
     */
    public static function execute(ImportLog $import): void
    {
        DB::transaction(function () use ($import): void {
            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($import->sorteo_id);
            $import = ImportLog::query()->lockForUpdate()->findOrFail($import->id);

            $motivo = self::motivoParaNoDescartar($import);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['error' => $motivo]);
            }

            $estabaConfirmada = $import->status === ImportStatus::Completada;

            $import->tickets()->delete();

            $import->update([
                'status' => ImportStatus::Descartada,
                'descartada_en' => now(),
                'descartada_por' => Auth::id(),
            ]);

            if ($estabaConfirmada) {
                ConfirmarImportacionPoceada::invalidarListasAfectadas($sorteo->id, $import);

                PrepararListasDeSorteo::dispatch($sorteo->id)->afterCommit();
            }
        });
    }
}
