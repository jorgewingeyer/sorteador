<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\TipoInstancia;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\TicketPoceadaDescartado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ResumenImportacionPoceada
 *
 * Arma, para el panel, el desglose de cada carga de Poceada del sorteo: contadores, errores, qué
 * pasa con cada fecha de venta frente a las diarias y si se puede confirmar o descartar.
 *
 * Aviso de cada fecha de venta: `diaria_pendiente` (juega su diaria y la final), `diaria_sorteada` (solo la
 * final), `final` (el día adicional de la final: solo la final), `sin_diaria` (un día sin diaria entre la
 * primera y la última diaria: no participa) y `fuera_de_promocion` (antes de la primera diaria o después de
 * la última: no participa). `descartados` indica que los tickets de esa fecha se descartaron al confirmar
 * porque su diaria ya se había sorteado; `descartados_al_confirmar` detalla los primeros, por línea del archivo.
 *
 * `sin_localidad` cuenta los tickets de la carga cuyo punto de venta no figura en el catálogo de agencias y
 * detalla los primeros puntos de venta: actualizar las agencias los completa.
 */
abstract class ResumenImportacionPoceada extends Action
{
    /** Tickets descartados al confirmar que se detallan por carga; el resto se ve en el listado de tickets. */
    public const DESCARTADOS_A_DETALLAR = 100;

    /** Puntos de venta sin localidad que se detallan por carga. */
    public const PUNTOS_SIN_LOCALIDAD_A_DETALLAR = 20;

    /**
     * @return list<array<string, mixed>>
     */
    public static function execute(Sorteo $sorteo): array
    {
        $diarias = $sorteo->instancias()
            ->where('tipo', TipoInstancia::Diaria)
            ->withCount('ganadores')
            ->orderBy('id')
            ->get()
            ->unique(fn ($diaria): string => $diaria->fecha_venta->format('Y-m-d'))
            ->keyBy(fn ($diaria): string => $diaria->fecha_venta->format('Y-m-d'));

        $finalConGanadores = ConfirmarImportacionPoceada::finalConGanadores($sorteo->id);
        $diaDeLaFinal = $sorteo->instancias()->where('tipo', TipoInstancia::Final)->value('fecha_venta');
        $diaDeLaFinal = $diaDeLaFinal === null ? null : Carbon::parse($diaDeLaFinal)->toDateString();
        $primerDia = $diarias->keys()->min();
        $ultimoDia = $diarias->keys()->max();
        $paraDescartar = DescartarImportacionPoceada::datosDelSorteo($sorteo->id);

        $importaciones = $sorteo->importaciones()->with('user')->orderByDesc('id')->get();
        $sinLocalidad = self::sinLocalidad($importaciones);

        return $importaciones->map(function (ImportLog $import) use ($diarias, $finalConGanadores, $diaDeLaFinal, $primerDia, $ultimoDia, $paraDescartar, $sinLocalidad): array {
            $resumen = $import->resumen ?? [];
            $porFecha = $resumen['por_fecha'] ?? [];
            ksort($porFecha);
            $descartadas = $import->fechas_descartadas ?? [];

            $fechas = [];
            foreach ($porFecha as $fecha => $tickets) {
                $diaria = $diarias->get($fecha);

                $fechas[] = [
                    'fecha' => $fecha,
                    'tickets' => (int) $tickets,
                    'aviso' => match (true) {
                        $diaria === null && $fecha === $diaDeLaFinal => 'final',
                        $diaria === null && ($primerDia === null || $fecha < $primerDia || $fecha > $ultimoDia) => 'fuera_de_promocion',
                        $diaria === null => 'sin_diaria',
                        ConfirmarImportacionPoceada::diariaYaSorteada($diaria) => 'diaria_sorteada',
                        default => 'diaria_pendiente',
                    },
                    'instancia' => $diaria?->nombre,
                    'descartados' => in_array($fecha, $descartadas, true),
                ];
            }

            $descartadosAlConfirmar = $descartadas === [] ? [] : $import->ticketsDescartados()
                ->orderBy('linea')
                ->limit(self::DESCARTADOS_A_DETALLAR)
                ->get(['id_ticket', 'fecha_venta', 'linea'])
                ->map(fn (TicketPoceadaDescartado $ticket): array => [
                    'ticket' => $ticket->id_ticket,
                    'fecha' => $ticket->fecha_venta->format('Y-m-d'),
                    'linea' => $ticket->linea,
                ])
                ->all();

            $motivoNoConfirmar = ConfirmarImportacionPoceada::motivo($import, $finalConGanadores);
            $motivoNoDescartar = DescartarImportacionPoceada::motivo($import, $paraDescartar);

            return [
                'id' => $import->id,
                'file_name' => $import->file_name,
                'sha256' => $import->sha256,
                'status' => $import->status->value,
                'created_at' => $import->created_at->toISOString(),
                'usuario' => $import->user?->name,
                'total_rows' => $import->total_rows,
                'procesadas' => $import->imported_rows + $import->skipped_rows,
                'resumen' => $resumen,
                'errores' => $import->error_log ?? [],
                'fechas' => $fechas,
                'descartados_al_confirmar' => $descartadosAlConfirmar,
                'sin_localidad' => $sinLocalidad[$import->id] ?? ['tickets' => 0, 'puntos' => 0, 'detalle' => []],
                'puede_confirmar' => $motivoNoConfirmar === null,
                'motivo_no_confirmar' => $motivoNoConfirmar,
                'puede_descartar' => $motivoNoDescartar === null,
                'motivo_no_descartar' => $motivoNoDescartar,
            ];
        })->all();
    }

    /**
     * Tickets sin localidad de cada carga ya procesada, por punto de venta, con más tickets primero. Una sola
     * consulta para todas las cargas, que recorre únicamente los tickets sin localidad (índice parcial).
     *
     * @param  Collection<int, ImportLog>  $importaciones
     * @return array<int, array{tickets: int, puntos: int, detalle: list<array{agencia: int, subagencia: int, tickets: int}>}>
     */
    private static function sinLocalidad(Collection $importaciones): array
    {
        $procesadas = $importaciones
            ->filter(fn (ImportLog $import): bool => in_array($import->status, [ImportStatus::PorConfirmar, ImportStatus::Completada], true))
            ->pluck('id')
            ->all();

        if ($procesadas === []) {
            return [];
        }

        return TicketPoceada::query()
            ->whereIn('import_log_id', $procesadas)
            ->whereNull('localidad')
            ->select(['import_log_id', 'agencia', 'subagencia'])
            ->selectRaw('count(*) as tickets')
            ->groupBy('import_log_id', 'agencia', 'subagencia')
            ->toBase()
            ->get()
            ->groupBy('import_log_id')
            ->map(function (Collection $filas): array {
                $puntos = $filas
                    ->map(fn (object $punto): array => [
                        'agencia' => (int) $punto->agencia,
                        'subagencia' => (int) $punto->subagencia,
                        'tickets' => (int) $punto->tickets,
                    ])
                    ->sortBy([['tickets', 'desc'], ['agencia', 'asc'], ['subagencia', 'asc']])
                    ->values();

                return [
                    'tickets' => $puntos->sum('tickets'),
                    'puntos' => $puntos->count(),
                    'detalle' => $puntos->take(self::PUNTOS_SIN_LOCALIDAD_A_DETALLAR)->all(),
                ];
            })
            ->all();
    }
}
