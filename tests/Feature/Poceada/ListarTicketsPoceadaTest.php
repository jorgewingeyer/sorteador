<?php

use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\ListarTicketsPoceada;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

/**
 * Número de ticket de 18 cifras.
 */
function ticketListado(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Carga con nombre propio y el desglose por fecha que deja el procesamiento.
 *
 * @param  array<string, array<int, int>>  $ticketsPorFecha
 */
function cargaListada(Sorteo $sorteo, string $nombre, array $ticketsPorFecha, ImportStatus $estado = ImportStatus::Completada): ImportLog
{
    $tickets = array_map(fn (array $numeros): array => array_map(ticketListado(...), $numeros), $ticketsPorFecha);
    $carga = cargaPoceada($sorteo, $tickets, $estado);
    $carga->update(['file_name' => $nombre, 'resumen' => ['por_fecha' => array_map('count', $tickets)]]);

    return $carga->refresh();
}

/**
 * @param  array<string, mixed>  $filtros
 * @return list<string>
 */
function ticketsListados(Sorteo $sorteo, array $filtros = []): array
{
    return array_column(ListarTicketsPoceada::execute($sorteo, $filtros)['data'], 'ticket');
}

beforeEach(function () {
    Queue::fake();
});

it('lists the tickets of the confirmed files by number, with their sale data and file', function () {
    $sorteo = sorteoPoceada();
    cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [30, 10]]);
    cargaListada($sorteo, 'AQP_22.txt', ['2026-12-22' => [20]]);
    cargaListada($sorteo, 'AQP_23.txt', ['2026-12-23' => [5]], ImportStatus::PorConfirmar);
    TicketPoceada::query()->where('id_ticket', ticketListado(10))->update(['localidad' => 'RESISTENCIA']);

    $listado = ListarTicketsPoceada::execute($sorteo, []);

    expect(array_column($listado['data'], 'ticket'))->toBe([ticketListado(10), ticketListado(20), ticketListado(30)])
        ->and($listado['data'][0])->toMatchArray([
            'fecha_venta' => '2026-12-21',
            'punto_venta' => 'Zona 1 · Agencia 002 · Subagencia 04',
            'localidad' => 'RESISTENCIA',
            'importe_centavos' => 150000,
            'reimpreso' => false,
            'archivo' => 'AQP_21.txt',
            'linea' => 2,
            'ganador_en' => [],
        ])
        ->and($listado['data'][1]['localidad'])->toBeNull()
        ->and($listado['meta']['total'])->toBe(3)
        ->and($listado['filtros'])->toBe(['estado' => 'incorporados', 'archivo' => null, 'fecha' => null, 'ticket' => null])
        ->and(array_column($listado['archivos'], 'nombre'))->toBe(['AQP_21.txt', 'AQP_22.txt'])
        ->and($listado['fechas'])->toBe(['2026-12-21', '2026-12-22']);
});

it('lists separately the tickets of a file waiting for confirmation', function () {
    $sorteo = sorteoPoceada();
    cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [1]]);
    cargaListada($sorteo, 'AQP_22.txt', ['2026-12-22' => [2]], ImportStatus::PorConfirmar);

    expect(ticketsListados($sorteo, ['estado' => 'por_confirmar']))->toBe([ticketListado(2)]);
});

it('filters by file, sale date and ticket number', function () {
    $sorteo = sorteoPoceada();
    $primera = cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [1, 2], '2026-12-20' => [3]]);
    cargaListada($sorteo, 'AQP_22.txt', ['2026-12-22' => [4]]);
    $deOtroSorteo = cargaListada(sorteoPoceada(), 'AQP_otro.txt', ['2026-12-22' => [9]]);

    expect(ticketsListados($sorteo, ['archivo' => (string) $primera->id]))->toBe([ticketListado(1), ticketListado(2), ticketListado(3)])
        ->and(ticketsListados($sorteo, ['fecha' => '2026-12-20']))->toBe([ticketListado(3)])
        ->and(ticketsListados($sorteo, ['ticket' => ' 4 ']))->toBe([ticketListado(4)])
        ->and(ticketsListados($sorteo, ['ticket' => ticketListado(2)]))->toBe([ticketListado(2)])
        ->and(ticketsListados($sorteo, ['ticket' => '1234567890123456789']))->toBe([])
        ->and(ListarTicketsPoceada::execute($sorteo, ['archivo' => $deOtroSorteo->id, 'fecha' => '2026-02-30', 'estado' => 'otro'])['filtros'])
        ->toBe(['estado' => 'incorporados', 'archivo' => null, 'fecha' => null, 'ticket' => null]);
});

it('pages the list fifty tickets at a time', function () {
    $sorteo = sorteoPoceada();
    cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => range(1, 51)]);

    $segunda = ListarTicketsPoceada::execute($sorteo, ['page' => '2']);

    expect($segunda['meta'])->toBe(['current_page' => 2, 'last_page' => 2, 'per_page' => 50, 'total' => 51, 'from' => 51, 'to' => 51])
        ->and(array_column($segunda['data'], 'ticket'))->toBe([ticketListado(51)]);
});

it('shows where a ticket won', function () {
    $sorteo = sorteoPoceada();
    cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [1, 2]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $ticket = TicketPoceada::where('id_ticket', ticketListado(2))->sole();
    Ganador::create([
        'instancia_sorteo_id' => $diaria->id,
        'carton_number' => $ticket->id_ticket,
        'premio_instancia_id' => $diaria->premiosInstancia()->sole()->id,
        'winning_position' => 1,
        'ticket_poceada_id' => $ticket->id,
    ]);

    expect(array_column(ListarTicketsPoceada::execute($sorteo, [])['data'], 'ganador_en'))->toBe([[], ['Sorteo diario 2026-12-21']]);
});

it('lists the tickets discarded on confirmation apart from the incorporated ones', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    InstanciaSorteo::query()->whereKey($diaria21->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $carga = cargaListada($sorteo, 'AQP_22.txt', ['2026-12-21' => [7, 3], '2026-12-22' => [5]], ImportStatus::PorConfirmar);

    ConfirmarImportacionPoceada::execute($carga, ['2026-12-21'], true);

    $descartados = ListarTicketsPoceada::execute($sorteo, ['estado' => 'descartados']);
    expect(array_column($descartados['data'], 'ticket'))->toBe([ticketListado(3), ticketListado(7)])
        ->and(array_column($descartados['data'], 'linea'))->toBe([2, 1])
        ->and($descartados['data'][0]['archivo'])->toBe('AQP_22.txt')
        ->and($descartados['data'][0]['donde_juega'])->toBeNull()
        ->and($descartados['fechas'])->toBe(['2026-12-21'])
        ->and(ticketsListados($sorteo))->toBe([ticketListado(5)])
        ->and(ListarTicketsPoceada::execute($sorteo, [])['fechas'])->toBe(['2026-12-22']);
});

it('says where each ticket plays, with the rule the audit uses for late files', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    diariaPoceada($sorteo, '2026-12-23');
    $final = finalPoceada($sorteo);
    InstanciaSorteo::query()->whereKey($final->id)->update(['fecha_venta' => '2026-12-25']);
    InstanciaSorteo::query()->whereKey($diaria21->id)->update(['estado' => InstanciaStatus::Finalizada, 'lista_armada_en' => '2026-12-21 18:00:00']);

    $antes = cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [1], '2026-12-22' => [2], '2026-12-20' => [3], '2026-12-23' => [4], '2026-12-25' => [5]]);
    $tarde = cargaListada($sorteo, 'AQP_22.txt', ['2026-12-21' => [6]]);
    ImportLog::query()->whereKey($antes->id)->update(['confirmada_en' => '2026-12-21 17:00:00']);
    ImportLog::query()->whereKey($tarde->id)->update(['confirmada_en' => '2026-12-22 09:00:00']);
    cargaListada($sorteo, 'AQP_23.txt', ['2026-12-21' => [7], '2026-12-23' => [8]], ImportStatus::PorConfirmar);

    $dondeJuega = fn (array $filtros): array => collect(ListarTicketsPoceada::execute($sorteo, $filtros)['data'])
        ->mapWithKeys(fn (array $fila): array => [(int) $fila['ticket'] => $fila['donde_juega']])
        ->all();

    expect($dondeJuega([]))->toBe([
        1 => ['tipo' => 'diaria_y_final', 'diaria' => 'Sorteo diario 2026-12-21'],
        2 => ['tipo' => 'sin_diaria', 'diaria' => null],
        3 => ['tipo' => 'fuera_de_promocion', 'diaria' => null],
        4 => ['tipo' => 'diaria_y_final', 'diaria' => 'Sorteo diario 2026-12-23'],
        5 => ['tipo' => 'solo_final_dia_adicional', 'diaria' => null],
        6 => ['tipo' => 'solo_final_por_llegar_tarde', 'diaria' => 'Sorteo diario 2026-12-21'],
    ])
        ->and($dondeJuega(['estado' => 'por_confirmar']))->toBe([
            7 => ['tipo' => 'a_elegir_al_confirmar', 'diaria' => 'Sorteo diario 2026-12-21'],
            8 => ['tipo' => 'diaria_y_final', 'diaria' => 'Sorteo diario 2026-12-23'],
        ]);
});

it('shows the tickets of a Poceada sorteo on the participants page', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    cargaListada($sorteo, 'AQP_21.txt', ['2026-12-21' => [1]]);

    $this->get(route('participantes', ['sorteo_id' => $sorteo->id, 'ticket' => '1']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('participantes/participantes')
            ->where('participantes', null)
            ->where('ticketsPoceada.meta.total', 1)
            ->where('ticketsPoceada.data.0.ticket', ticketListado(1)));
});

it('does not list tickets on the participants page of a padrón sorteo', function () {
    $this->actingAs(User::factory()->create());
    $caso = crearSorteo();

    $this->get(route('participantes', ['sorteo_id' => $caso->sorteo->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('ticketsPoceada', null)->has('participantes'));
});
