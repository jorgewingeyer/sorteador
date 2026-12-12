<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ConfirmarImportacionPoceada
 *
 * Confirma una carga de Poceada procesada: sus tickets pasan a valer para los sorteos, se marcan
 * como desactualizadas las listas que ellos afectan (la final y las diarias de las fechas de venta
 * cargadas) y se despacha el armado de listas.
 */
abstract class ConfirmarImportacionPoceada extends Action
{
    public static function motivoParaNoConfirmar(ImportLog $import): ?string
    {
        if ($import->status !== ImportStatus::PorConfirmar) {
            return 'Solo se puede confirmar un archivo procesado que espera confirmación.';
        }

        if (self::finalConGanadores($import->sorteo_id)) {
            return 'La final ya tiene ganadores: no se pueden sumar tickets.';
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

            $motivo = self::motivoParaNoConfirmar($import);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['error' => $motivo]);
            }

            $import->update([
                'status' => ImportStatus::Completada,
                'confirmada_en' => now(),
                'confirmada_por' => Auth::id(),
            ]);

            self::invalidarListasAfectadas($sorteo->id, $import);

            PrepararListasDeSorteo::dispatch($sorteo->id)->afterCommit();
        });
    }

    /**
     * Marca como desactualizadas las listas pendientes y sin ganadores que dependen de la carga.
     */
    public static function invalidarListasAfectadas(int $sorteoId, ImportLog $import): void
    {
        $fechas = array_keys($import->resumen['por_fecha'] ?? []);

        InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('estado', InstanciaStatus::Pendiente)
            ->whereDoesntHave('ganadores')
            ->where(function ($query) use ($fechas): void {
                $query->where('tipo', TipoInstancia::Final)
                    ->orWhere(function ($diarias) use ($fechas): void {
                        $diarias->where('tipo', TipoInstancia::Diaria)->where(fn ($porFecha) => self::conFechaDeVentaEn($porFecha, $fechas));
                    });
            })
            ->update(['lista_armada_en' => null]);
    }

    /**
     * Limita la consulta a las instancias cuya fecha de venta es una de las dadas (Y-m-d).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<InstanciaSorteo>  $query
     * @param  array<int, string>  $fechas
     */
    public static function conFechaDeVentaEn($query, array $fechas): void
    {
        $query->whereRaw('1 = 0');

        foreach ($fechas as $fecha) {
            $query->orWhereDate('fecha_venta', $fecha);
        }
    }

    public static function finalConGanadores(int $sorteoId): bool
    {
        return InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('tipo', TipoInstancia::Final)
            ->whereHas('ganadores')
            ->exists();
    }
}
