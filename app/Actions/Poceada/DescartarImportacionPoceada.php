<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\ImportStatus;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\SorteoAudit;
use App\Models\TicketPoceada;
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
 * Una carga confirmada no se descarta si intervino en un sorteo ya realizado (una auditoría vigente la
 * cita: se perderían los tickets con que se sorteó), si un ganador tiene un ticket suyo, si una carga
 * confirmada posterior omitió tickets de ella por repetidos (se perderían también para esa carga) o
 * mientras otra carga está en proceso o por confirmar. Una carga cuyas ventas solo cayeron en diarias ya sorteadas, pero que no intervino en ningún
 * sorteo, sí se puede descartar.
 *
 * Orden de bloqueo: instancias pendientes, después el sorteo y por último la carga (el mismo que
 * ExecuteSorteoAction, instancia y luego sorteo), para no trabarse con un sorteo en curso ni borrar
 * el ticket de un ganador que se está grabando.
 */
abstract class DescartarImportacionPoceada extends Action
{
    public const YA_DESCARTADA = 'Este archivo ya fue descartado.';

    public const OTRA_SIN_TERMINAR = 'Hay otro archivo en proceso o sin confirmar: confírmalo o descártalo antes de descartar este.';

    public const CON_GANADORES = 'No se puede descartar: hay ganadores con tickets de este archivo.';

    public static function motivoParaNoDescartar(ImportLog $import): ?string
    {
        return self::motivo($import, self::datosDelSorteo($import->sorteo_id));
    }

    /**
     * Lo que hace falta saber del sorteo para decidir si sus cargas se pueden descartar, en pocas consultas:
     * qué cargas citan las auditorías vigentes (con el nombre de la primera instancia que las cita), qué
     * cargas tienen tickets de ganadores, qué cargas confirmadas omitieron tickets de otras por repetidos y
     * si hay una carga sin terminar.
     *
     * @return array{citadas: array<int, string>, con_ganadores: array<int, true>, omitidas_por: array<int, list<array{archivo: string, tickets: int}>>, hay_sin_terminar: bool}
     */
    public static function datosDelSorteo(int $sorteoId): array
    {
        $citadas = [];

        SorteoAudit::query()
            ->whereNull('anulada_en')
            ->whereHas('instanciaSorteo', fn ($instancia) => $instancia->where('sorteo_id', $sorteoId))
            ->with('instanciaSorteo:id,nombre')
            ->orderBy('id')
            ->get(['id', 'instancia_sorteo_id', 'snapshot_data'])
            ->each(function (SorteoAudit $auditoria) use (&$citadas): void {
                foreach ($auditoria->snapshot_data['importaciones'] ?? [] as $importacion) {
                    $citadas[(int) $importacion['id']] ??= (string) $auditoria->instanciaSorteo?->nombre;
                }
            });

        $conGanadores = TicketPoceada::query()
            ->whereIn('id', Ganador::query()
                ->whereNotNull('ticket_poceada_id')
                ->whereHas('instanciaSorteo', fn ($instancia) => $instancia->where('sorteo_id', $sorteoId))
                ->select('ticket_poceada_id'))
            ->distinct()
            ->pluck('import_log_id')
            ->mapWithKeys(fn ($id): array => [(int) $id => true])
            ->all();

        $omitidasPor = [];
        $haySinTerminar = false;

        ImportLog::query()
            ->where('sorteo_id', $sorteoId)
            ->whereIn('status', [ImportStatus::Completada, ImportStatus::Procesando, ImportStatus::PorConfirmar])
            ->orderBy('id')
            ->get(['id', 'file_name', 'status', 'resumen'])
            ->each(function (ImportLog $carga) use (&$omitidasPor, &$haySinTerminar): void {
                if ($carga->status !== ImportStatus::Completada) {
                    $haySinTerminar = true;

                    return;
                }

                foreach ($carga->resumen['ya_cargados_en'] ?? [] as $origen => $tickets) {
                    if ((int) $tickets > 0 && (int) $origen !== $carga->id) {
                        $omitidasPor[(int) $origen][] = ['archivo' => $carga->file_name, 'tickets' => (int) $tickets];
                    }
                }
            });

        return ['citadas' => $citadas, 'con_ganadores' => $conGanadores, 'omitidas_por' => $omitidasPor, 'hay_sin_terminar' => $haySinTerminar];
    }

    /**
     * Motivo a partir de datos ya consultados (datosDelSorteo), para evaluar varias cargas sin una consulta por cada una.
     *
     * @param  array{citadas: array<int, string>, con_ganadores: array<int, true>, omitidas_por: array<int, list<array{archivo: string, tickets: int}>>, hay_sin_terminar: bool}  $datos
     */
    public static function motivo(ImportLog $import, array $datos): ?string
    {
        if ($import->status === ImportStatus::Descartada) {
            return self::YA_DESCARTADA;
        }

        if ($import->status !== ImportStatus::Completada) {
            return null;
        }

        if (isset($datos['citadas'][$import->id])) {
            return "No se puede descartar: el archivo intervino en un sorteo ya realizado ({$datos['citadas'][$import->id]}) y su auditoría lo cita.";
        }

        if (isset($datos['con_ganadores'][$import->id])) {
            return self::CON_GANADORES;
        }

        $omitida = $datos['omitidas_por'][$import->id][0] ?? null;

        if ($omitida !== null) {
            return "No se puede descartar: el archivo \"{$omitida['archivo']}\" trae {$omitida['tickets']} tickets de este que se omitieron como repetidos. Descarta primero ese archivo.";
        }

        if ($datos['hay_sin_terminar']) {
            return self::OTRA_SIN_TERMINAR;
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

            ExigirSinSorteoEnCurso::execute($import->sorteo_id);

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
                ConfirmarImportacionPoceada::despacharArmadoDeListas($import->sorteo_id);
            }
        });
    }
}
