<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\TicketPoceadaDescartado;
use Illuminate\Support\Collection;

/**
 * ListarTicketsPoceada
 *
 * Listado paginado de los tickets de un sorteo Estímulo Poceada, para consultarlos desde el panel. Según el
 * estado elegido muestra los incorporados (de archivos confirmados), los de archivos por confirmar o los
 * descartados al confirmar por ser de diarias ya sorteadas. Se filtra por archivo, fecha de venta y número de
 * ticket, y se ordena por número de ticket. Solo lee: no cambia tickets ni listas.
 */
abstract class ListarTicketsPoceada extends Action
{
    public const POR_PAGINA = 50;

    public const INCORPORADOS = 'incorporados';

    public const POR_CONFIRMAR = 'por_confirmar';

    public const DESCARTADOS = 'descartados';

    private const ESTADOS = [self::INCORPORADOS, self::POR_CONFIRMAR, self::DESCARTADOS];

    private const COLUMNAS = ['id', 'import_log_id', 'id_ticket', 'fecha_venta', 'vendido_en', 'zona', 'agencia', 'subagencia', 'terminal', 'importe_centavos', 'cantidad_apuestas', 'estado', 'linea'];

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
        $ganadores = $estado === self::DESCARTADOS ? collect() : self::ganadores(collect($pagina->items())->pluck('id')->all());

        return [
            'data' => collect($pagina->items())->map(fn (TicketPoceada|TicketPoceadaDescartado $item): array => [
                'id' => $item->id,
                'ticket' => $item->id_ticket,
                'fecha_venta' => $item->fecha_venta->format('Y-m-d'),
                'vendido_en' => $item->vendido_en->toJSON(),
                'punto_venta' => sprintf('Zona %d · Agencia %03d · Subagencia %02d', $item->zona, $item->agencia, $item->subagencia),
                'terminal' => $item->terminal,
                'importe_centavos' => $item->importe_centavos,
                'cantidad_apuestas' => $item->cantidad_apuestas,
                'reimpreso' => $item->estado === 'R',
                'archivo' => (string) $nombres->get($item->import_log_id, ''),
                'linea' => $item->linea,
                'ganador_en' => $ganadores->get($item->id, []),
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
            ->get(['id', 'file_name', 'resumen', 'fechas_descartadas']);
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
