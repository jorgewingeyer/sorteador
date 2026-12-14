<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ConfirmarImportacionPoceada
 *
 * Confirma una carga de Poceada procesada: sus tickets pasan a valer para los sorteos, se marcan
 * como desactualizadas las listas que ellos afectan (la final y las diarias de las fechas de venta
 * cargadas) y, una vez confirmada la transacción, se despacha el armado de listas.
 *
 * Orden de bloqueo: instancias pendientes, después el sorteo y por último la carga. Es el mismo orden
 * que sigue ExecuteSorteoAction (instancia y luego sorteo), de modo que una confirmación o un
 * descarte concurrentes con un sorteo no se traban entre sí ni pisan a un ganador que se está grabando.
 */
abstract class ConfirmarImportacionPoceada extends Action
{
    /** Con la final sorteada ya no entran tickets: ni se confirma ni se sube otro archivo (ImportarArchivoPoceada). */
    public const FINAL_CON_GANADORES = 'La final ya tiene ganadores: no se pueden sumar tickets.';

    public static function motivoParaNoConfirmar(ImportLog $import): ?string
    {
        return self::motivo($import, $import->status === ImportStatus::PorConfirmar && self::finalConGanadores($import->sorteo_id));
    }

    /**
     * Motivo a partir de datos ya consultados, para evaluar varias cargas sin una consulta por cada una.
     */
    public static function motivo(ImportLog $import, bool $finalConGanadores): ?string
    {
        if ($import->status !== ImportStatus::PorConfirmar) {
            return 'Solo se puede confirmar un archivo procesado que espera confirmación.';
        }

        if ($finalConGanadores) {
            return self::FINAL_CON_GANADORES;
        }

        return null;
    }

    /**
     * Bloquea en el orden común (instancias pendientes, sorteo, carga) y devuelve la carga bloqueada.
     */
    public static function bloquearEnOrden(int $sorteoId, int $importId): ImportLog
    {
        self::bloquearInstanciasPendientes($sorteoId);

        Sorteo::query()->lockForUpdate()->findOrFail($sorteoId);

        return ImportLog::query()->lockForUpdate()->findOrFail($importId);
    }

    /**
     * Bloquea las instancias pendientes del sorteo, por id: el primer paso del orden común de bloqueo.
     * Con `$yLaInstancia` bloquea también esa, aunque ya haya finalizado, en el mismo orden por id: así
     * nunca se bloquea una instancia fuera de orden (quien la pidió la rechaza después, si corresponde).
     */
    public static function bloquearInstanciasPendientes(int $sorteoId, ?int $yLaInstancia = null): void
    {
        InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where(fn ($query) => $query->where('estado', InstanciaStatus::Pendiente)
                ->when($yLaInstancia !== null, fn ($query) => $query->orWhere('id', $yLaInstancia)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * @throws ValidationException
     */
    public static function execute(ImportLog $import): void
    {
        DB::transaction(function () use ($import): void {
            $import = self::bloquearEnOrden($import->sorteo_id, $import->id);

            ExigirSinSorteoEnCurso::execute($import->sorteo_id);

            $motivo = self::motivoParaNoConfirmar($import);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['error' => $motivo]);
            }

            $import->update([
                'status' => ImportStatus::Completada,
                'confirmada_en' => now(),
                'confirmada_por' => Auth::id(),
            ]);

            self::invalidarListasAfectadas($import->sorteo_id, $import);

            self::despacharArmadoDeListas($import->sorteo_id);
        });
    }

    /**
     * Despacha el armado de listas después de confirmarse la transacción. Si no se puede encolar, el error
     * se reporta sin propagarse: la confirmación o el descarte ya quedaron grabados y no deben parecer
     * fallidos. Las listas se pueden preparar después con el botón de cada instancia.
     */
    public static function despacharArmadoDeListas(int $sorteoId): void
    {
        DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new PrepararListasDeSorteo($sorteoId)), report: true));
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
            ->update(['lista_armada_en' => null, 'lista_error' => null, 'lista_fechas_de_venta' => null]);
    }

    /**
     * Limita la consulta a las filas cuya fecha de venta es una de las dadas (Y-m-d). Compara por día
     * (whereDate), así sirve igual en PostgreSQL y en SQLite, que guarda las fechas como texto.
     *
     * @param  Builder<InstanciaSorteo>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int, string>  $fechas
     */
    public static function conFechaDeVentaEn($query, array $fechas, string $columna = 'fecha_venta'): void
    {
        $query->whereRaw('1 = 0');

        foreach ($fechas as $fecha) {
            $query->orWhereDate($columna, $fecha);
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
