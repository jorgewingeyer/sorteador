<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\TipoInstancia;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\TicketPoceadaDescartado;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ListarTicketsPoceada
 *
 * Listado paginado de los tickets de un sorteo Estímulo Poceada, para consultarlos desde el panel. Según el
 * estado elegido muestra los incorporados (de archivos confirmados), los de archivos por confirmar o los
 * descartados al confirmar por ser de diarias ya sorteadas. Se filtra por archivo, fecha de venta y número de
 * ticket, y se ordena por número de ticket. Solo lee: no cambia tickets ni listas.
 *
 * Para cada ticket que no se descartó indica dónde juega, con las reglas de la confirmación: en la diaria de su
 * fecha de venta y en la final; solo en la final si es del día adicional de la final o si su archivo se confirmó
 * después de armarse la lista de su diaria ya sorteada (la misma regla con que la auditoría registra los archivos
 * de una lista); en ningún sorteo si su fecha no tiene diaria. Los de un archivo por confirmar cuya diaria ya se
 * sorteó quedan a elegir al confirmar.
 */
abstract class ListarTicketsPoceada extends Action
{
    public const POR_PAGINA = 50;

    public const INCORPORADOS = 'incorporados';

    public const POR_CONFIRMAR = 'por_confirmar';

    public const DESCARTADOS = 'descartados';

    private const ESTADOS = [self::INCORPORADOS, self::POR_CONFIRMAR, self::DESCARTADOS];

    public const DIARIA_Y_FINAL = 'diaria_y_final';

    public const SOLO_FINAL_POR_LLEGAR_TARDE = 'solo_final_por_llegar_tarde';

    public const SOLO_FINAL_DIA_ADICIONAL = 'solo_final_dia_adicional';

    public const A_ELEGIR_AL_CONFIRMAR = 'a_elegir_al_confirmar';

    public const SIN_DIARIA = 'sin_diaria';

    public const FUERA_DE_PROMOCION = 'fuera_de_promocion';

    private const COLUMNAS = ['id', 'import_log_id', 'id_ticket', 'fecha_venta', 'vendido_en', 'zona', 'agencia', 'subagencia', 'terminal', 'importe_centavos', 'cantidad_apuestas', 'estado', 'linea', 'localidad'];

    /**
     * @param  array<string, mixed>  $filtros  `estado`, `archivo` (id de la carga), `fecha` (Y-m-d), `ticket` y `page`
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null},
     *     filtros: array{estado: string, archivo: int|null, fecha: string|null, ticket: string|null},
     *     archivos: list<array{id: int, nombre: string}>,
     *     fechas: list<string>
     * }
     */
    public static function execute(Sorteo $sorteo, array $filtros): array
    {
        $estado = in_array($filtros['estado'] ?? null, self::ESTADOS, true) ? $filtros['estado'] : self::INCORPORADOS;
        $cargas = self::cargas($sorteo, $estado);

        $archivo = filter_var($filtros['archivo'] ?? null, FILTER_VALIDATE_INT);
        $archivo = $archivo !== false && $cargas->contains('id', $archivo) ? $archivo : null;
        $fecha = self::fecha($filtros['fecha'] ?? null);
        $ticket = self::ticket($filtros['ticket'] ?? null);

        $query = $estado === self::DESCARTADOS ? TicketPoceadaDescartado::query() : TicketPoceada::query();
        $pagina = $query
            ->where('sorteo_id', $sorteo->id)
            ->whereIn('import_log_id', $archivo !== null ? [$archivo] : $cargas->pluck('id')->all())
            ->when($fecha !== null, fn ($query) => $query->whereDate('fecha_venta', $fecha))
            ->when($ticket !== null, fn ($query) => $query->where('id_ticket', $ticket))
            ->orderBy('id_ticket')
            ->orderBy('id')
            ->paginate(self::POR_PAGINA, self::COLUMNAS, 'page', max(1, (int) ($filtros['page'] ?? 1)));

        $nombres = $cargas->pluck('file_name', 'id');
        $confirmadas = $cargas->pluck('confirmada_en', 'id');
        $descartados = $estado === self::DESCARTADOS;
        $ganadores = $descartados ? collect() : self::ganadores(collect($pagina->items())->pluck('id')->all());
        $promocion = $descartados ? null : self::promocion($sorteo);

        return [
            'data' => collect($pagina->items())->map(fn (TicketPoceada|TicketPoceadaDescartado $item): array => [
                'id' => $item->id,
                'ticket' => $item->id_ticket,
                'fecha_venta' => $item->fecha_venta->format('Y-m-d'),
                'vendido_en' => $item->vendido_en->toJSON(),
                'punto_venta' => sprintf('Zona %d · Agencia %03d · Subagencia %02d', $item->zona, $item->agencia, $item->subagencia),
                'localidad' => $item->localidad,
                'terminal' => $item->terminal,
                'importe_centavos' => $item->importe_centavos,
                'cantidad_apuestas' => $item->cantidad_apuestas,
                'reimpreso' => $item->estado === 'R',
                'archivo' => (string) $nombres->get($item->import_log_id, ''),
                'linea' => $item->linea,
                'ganador_en' => $ganadores->get($item->id, []),
                'donde_juega' => $promocion === null ? null : self::dondeJuega(
                    $item->fecha_venta->format('Y-m-d'),
                    $estado === self::POR_CONFIRMAR,
                    $confirmadas->get($item->import_log_id),
                    $promocion,
                ),
            ])->all(),
            'meta' => [
                'current_page' => $pagina->currentPage(),
                'last_page' => $pagina->lastPage(),
                'per_page' => $pagina->perPage(),
                'total' => $pagina->total(),
                'from' => $pagina->firstItem(),
                'to' => $pagina->lastItem(),
            ],
            'filtros' => ['estado' => $estado, 'archivo' => $archivo, 'fecha' => $fecha, 'ticket' => $ticket],
            'archivos' => $cargas->map(fn (ImportLog $carga): array => ['id' => $carga->id, 'nombre' => $carga->file_name])->values()->all(),
            'fechas' => self::fechasDeLasCargas($cargas, $estado),
        ];
    }

    /**
     * Las cargas cuyos tickets corresponden al estado: confirmadas, por confirmar, o confirmadas con fechas descartadas.
     *
     * @return Collection<int, ImportLog>
     */
    private static function cargas(Sorteo $sorteo, string $estado): Collection
    {
        return $sorteo->importaciones()
            ->where('status', $estado === self::POR_CONFIRMAR ? ImportStatus::PorConfirmar : ImportStatus::Completada)
            ->when($estado === self::DESCARTADOS, fn ($query) => $query->whereNotNull('fechas_descartadas'))
            ->orderBy('id')
            ->get(['id', 'file_name', 'resumen', 'fechas_descartadas', 'confirmada_en']);
    }

    /**
     * Las diarias del sorteo por fecha de venta (si hubiera dos para una fecha, la primera), el día adicional
     * de la final y la primera y la última fecha con diaria.
     *
     * @return array{diarias: Collection<string, InstanciaSorteo>, dia_de_la_final: string|null, primer_dia: string|null, ultimo_dia: string|null}
     */
    private static function promocion(Sorteo $sorteo): array
    {
        $diarias = $sorteo->instancias()
            ->where('tipo', TipoInstancia::Diaria)
            ->withCount('ganadores')
            ->orderBy('id')
            ->get(['id', 'sorteo_id', 'nombre', 'estado', 'fecha_venta', 'lista_armada_en'])
            ->unique(fn (InstanciaSorteo $diaria): string => $diaria->fecha_venta->format('Y-m-d'))
            ->keyBy(fn (InstanciaSorteo $diaria): string => $diaria->fecha_venta->format('Y-m-d'));
        $diaDeLaFinal = $sorteo->instancias()->where('tipo', TipoInstancia::Final)->value('fecha_venta');

        return [
            'diarias' => $diarias,
            'dia_de_la_final' => $diaDeLaFinal === null ? null : Carbon::parse($diaDeLaFinal)->toDateString(),
            'primer_dia' => $diarias->keys()->min(),
            'ultimo_dia' => $diarias->keys()->max(),
        ];
    }

    /**
     * Dónde juega un ticket según su fecha de venta y si su archivo está por confirmar o cuándo se confirmó.
     *
     * @param  array{diarias: Collection<string, InstanciaSorteo>, dia_de_la_final: string|null, primer_dia: string|null, ultimo_dia: string|null}  $promocion
     * @return array{tipo: string, diaria: string|null}
     */
    private static function dondeJuega(string $fecha, bool $porConfirmar, ?CarbonInterface $confirmadaEn, array $promocion): array
    {
        $diaria = $promocion['diarias']->get($fecha);

        $tipo = match (true) {
            $diaria === null && $fecha === $promocion['dia_de_la_final'] => self::SOLO_FINAL_DIA_ADICIONAL,
            $diaria === null && ($promocion['primer_dia'] === null || $fecha < $promocion['primer_dia'] || $fecha > $promocion['ultimo_dia']) => self::FUERA_DE_PROMOCION,
            $diaria === null => self::SIN_DIARIA,
            ! ConfirmarImportacionPoceada::diariaYaSorteada($diaria) => self::DIARIA_Y_FINAL,
            $porConfirmar => self::A_ELEGIR_AL_CONFIRMAR,
            $confirmadaEn !== null && $diaria->lista_armada_en !== null && $confirmadaEn->lte($diaria->lista_armada_en) => self::DIARIA_Y_FINAL,
            default => self::SOLO_FINAL_POR_LLEGAR_TARDE,
        };

        return ['tipo' => $tipo, 'diaria' => $diaria?->nombre];
    }

    /**
     * Las fechas de venta que tienen tickets en esas cargas, para el filtro.
     *
     * @param  Collection<int, ImportLog>  $cargas
     * @return list<string>
     */
    private static function fechasDeLasCargas(Collection $cargas, string $estado): array
    {
        return $cargas
            ->flatMap(function (ImportLog $carga) use ($estado): array {
                $descartadas = $carga->fechas_descartadas ?? [];

                return $estado === self::DESCARTADOS
                    ? $descartadas
                    : array_values(array_diff(array_keys($carga->resumen['por_fecha'] ?? []), $descartadas));
            })
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Nombres de las instancias en que ganó cada ticket, por id de ticket.
     *
     * @param  list<int>  $ticketIds
     * @return Collection<int, list<string>>
     */
    private static function ganadores(array $ticketIds): Collection
    {
        if ($ticketIds === []) {
            return collect();
        }

        return Ganador::query()
            ->whereIn('ticket_poceada_id', $ticketIds)
            ->with('instanciaSorteo:id,nombre')
            ->orderBy('id')
            ->get(['id', 'ticket_poceada_id', 'instancia_sorteo_id'])
            ->groupBy('ticket_poceada_id')
            ->map(fn (Collection $deUnTicket): array => $deUnTicket->map(fn (Ganador $ganador): string => (string) $ganador->instanciaSorteo?->nombre)->unique()->values()->all());
    }

    private static function fecha(mixed $valor): ?string
    {
        if (! is_string($valor) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $partes) !== 1) {
            return null;
        }

        return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]) ? $valor : null;
    }

    /**
     * El número de ticket buscado, con ceros a la izquierda hasta 18 cifras. Se ignora todo lo que no sea dígito.
     */
    private static function ticket(mixed $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', is_scalar($valor) ? (string) $valor : '');

        if ($digitos === '' || $digitos === null) {
            return null;
        }

        return strlen($digitos) <= 18 ? str_pad($digitos, 18, '0', STR_PAD_LEFT) : $digitos;
    }
}
