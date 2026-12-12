<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DescartarImportacionPoceada
 *
 * Descarta una carga de Poceada: borra sus tickets y conserva el registro de la carga. Si la carga
 * ya estaba confirmada, invalida las listas que dependían de ella. Si estaba confirmada, en proceso o por
 * confirmar, despacha el armado de listas: las instancias que esperaban a que terminara se arman.
 *
 * Orden de bloqueo: instancias pendientes, después el sorteo y por último la carga (el mismo que
 * ExecuteSorteoAction, instancia y luego sorteo), para no trabarse con un sorteo en curso ni borrar
 * el ticket de un ganador que se está grabando.
 */
abstract class DescartarImportacionPoceada extends Action
{
    public static function motivoParaNoDescartar(ImportLog $import): ?string
    {
        if ($import->status !== ImportStatus::Completada) {
            return self::motivo($import, [], false);
        }

        $fechas = array_keys($import->resumen['por_fecha'] ?? []);

        $fechasConGanadores = InstanciaSorteo::query()
            ->where('sorteo_id', $import->sorteo_id)
            ->where('tipo', TipoInstancia::Diaria)
            ->where(fn ($porFecha) => ConfirmarImportacionPoceada::conFechaDeVentaEn($porFecha, $fechas))
            ->whereHas('ganadores')
            ->pluck('fecha_venta')
            ->map(fn ($fecha): string => $fecha->format('Y-m-d'))
            ->all();

        return self::motivo($import, $fechasConGanadores, $fechasConGanadores === [] && ConfirmarImportacionPoceada::finalConGanadores($import->sorteo_id));
    }

    /**
     * Motivo a partir de datos ya consultados, para evaluar varias cargas sin una consulta por cada una.
     *
     * @param  array<int, string>  $fechasConGanadores  Fechas de venta (Y-m-d) con una diaria que ya tiene ganadores
     */
    public static function motivo(ImportLog $import, array $fechasConGanadores, bool $finalConGanadores): ?string
    {
        if ($import->status === ImportStatus::Descartada) {
            return 'Este archivo ya fue descartado.';
        }

        if ($import->status !== ImportStatus::Completada) {
            return null;
        }

        $afectadas = array_intersect(array_keys($import->resumen['por_fecha'] ?? []), $fechasConGanadores);

        if ($afectadas !== []) {
            sort($afectadas);

            return 'No se puede descartar: la diaria del '.Carbon::parse($afectadas[0])->format('d/m/Y').' ya tiene ganadores.';
        }

        if ($finalConGanadores) {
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
            $import = ConfirmarImportacionPoceada::bloquearEnOrden($import->sorteo_id, $import->id);

            $motivo = self::motivoParaNoDescartar($import);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['error' => $motivo]);
            }

            $estadoAnterior = $import->status;

            $import->tickets()->delete();

            $import->update([
                'status' => ImportStatus::Descartada,
                'descartada_en' => now(),
                'descartada_por' => Auth::id(),
            ]);

            if ($estadoAnterior === ImportStatus::Completada) {
                ConfirmarImportacionPoceada::invalidarListasAfectadas($import->sorteo_id, $import);
            }

            if (in_array($estadoAnterior, [ImportStatus::Completada, ImportStatus::Procesando, ImportStatus::PorConfirmar], true)) {
                PrepararListasDeSorteo::dispatch($import->sorteo_id)->afterCommit();
            }
        });
    }
}
