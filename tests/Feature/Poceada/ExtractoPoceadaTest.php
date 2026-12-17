<?php

use App\Actions\Poceada\ExtractoPoceada;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    // Finalizar una instancia de Poceada encola el armado de las listas, que estas pruebas no necesitan
    Queue::fake();
});

/**
 * Registra como ganador del premio en la posición dada al ticket indicado, vendido en la zona, agencia y
 * subagencia dadas.
 */
function ganadorDelExtracto(InstanciaSorteo $instancia, string $idTicket, int $posicion, int $zona, int $agencia, int $subagencia): Ganador
{
    $ticket = TicketPoceada::where('id_ticket', $idTicket)->sole();
    $ticket->update(['zona' => $zona, 'agencia' => $agencia, 'subagencia' => $subagencia]);

    return Ganador::create([
        'instancia_sorteo_id' => $instancia->id,
        'carton_number' => $idTicket,
        'premio_instancia_id' => $instancia->premiosInstancia()->where('posicion', $posicion)->sole()->id,
        'winning_position' => $posicion,
        'ticket_poceada_id' => $ticket->id,
    ]);
}

/**
 * Finaliza la instancia como sorteada en la fecha y hora dadas.
 */
function finalizarParaExtracto(InstanciaSorteo $instancia, string $fechaEjecucion): InstanciaSorteo
{
    $instancia->update(['estado' => InstanciaStatus::Finalizada, 'fecha_ejecucion' => $fechaEjecucion]);

    return $instancia->refresh();
}

/**
 * Diaria de los tickets vendidos el lunes 21/12/2026, sorteada el martes 22 a la mañana, con cuatro ganadores en
 * dos zonas.
 */
function diariaConGanadores(Sorteo $sorteo): InstanciaSorteo
{
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000011', '000000000000000012', '000000000000000013', '000000000000000014']]);
    $diaria = diariaPoceada($sorteo, '2026-12-21', [1, 3]);

    ganadorDelExtracto($diaria, '000000000000000011', 2, 3, 645, 0);
    ganadorDelExtracto($diaria, '000000000000000012', 1, 3, 73, 5);
    ganadorDelExtracto($diaria, '000000000000000013', 2, 1, 755, 0);
    ganadorDelExtracto($diaria, '000000000000000014', 2, 3, 196, 11);

    return finalizarParaExtracto($diaria, '2026-12-22 10:00:00');
}

it('lists the winners of a daily by zone, under the name of the sorteo', function () {
    $sorteo = sorteoPoceada();
    $sorteo->update(['nombre' => 'Sorteo estímulo Poceada número 2398']);
    $diaria = diariaConGanadores($sorteo);

    expect(ExtractoPoceada::execute($diaria))->toBe([
        'dia' => 'MARTES',
        'fecha' => '22/12/26',
        'titulo' => 'SORTEO ESTÍMULO POCEADA NÚMERO 2398',
        'secciones' => [
            [
                'titulo' => null,
                'zonas' => [
                    ['zona' => 1, 'ganadores' => [
                        ['ticket' => '000 000 000 000 000 013', 'agencia' => 755, 'subagencia' => 0, 'premio' => 'Premio 2'],
                    ]],
                    ['zona' => 3, 'ganadores' => [
                        ['ticket' => '000 000 000 000 000 012', 'agencia' => 73, 'subagencia' => 5, 'premio' => 'Premio 1'],
                        ['ticket' => '000 000 000 000 000 011', 'agencia' => 645, 'subagencia' => 0, 'premio' => 'Premio 2'],
                        ['ticket' => '000 000 000 000 000 014', 'agencia' => 196, 'subagencia' => 11, 'premio' => 'Premio 2'],
                    ]],
                ],
            ],
        ],
        'firmantes' => [
            ['nombre' => '', 'cargo' => 'ESCRIBANO/A'],
            ['nombre' => '', 'cargo' => 'DIRECCIÓN DE QUINIELA'],
        ],
        'archivo' => 'extracto-poceada-2026-12-21.pdf',
    ]);
});

it('lists every daily by sale date and then the final in the final extract', function () {
    $sorteo = sorteoPoceada();
    $lunes = diariaConGanadores($sorteo);
    cargaPoceada($sorteo, ['2026-12-22' => ['000000000000000021']]);
    $martes = diariaPoceada($sorteo, '2026-12-22');
    ganadorDelExtracto($martes, '000000000000000021', 1, 9, 441, 1);
    // Sorteada antes que la del lunes: las partes siguen la fecha de venta, no la del sorteo
    finalizarParaExtracto($martes, '2026-12-22 09:00:00');
    $final = finalPoceada($sorteo);
    ganadorDelExtracto($final, '000000000000000012', 1, 3, 73, 5);
    finalizarParaExtracto($final, '2026-12-26 21:00:00');

    $extracto = ExtractoPoceada::execute($final);

    expect($extracto['dia'])->toBe('SÁBADO')
        ->and($extracto['fecha'])->toBe('26/12/26')
        ->and($extracto['titulo'])->toBe('EXTRACTO FINAL: POCEADA TEST')
        ->and($extracto['archivo'])->toBe('extracto-final-poceada-2026-12-26.pdf')
        ->and(array_column($extracto['secciones'], 'titulo'))->toBe([
            'DIARIA DEL LUNES 21/12/26',
            'DIARIA DEL MARTES 22/12/26',
            'FINAL DEL SÁBADO 26/12/26',
        ])
        ->and($extracto['secciones'][0])->toBe(['titulo' => 'DIARIA DEL LUNES 21/12/26'] + ExtractoPoceada::execute($lunes)['secciones'][0])
        ->and($extracto['secciones'][1]['zonas'])->toBe([
            ['zona' => 9, 'ganadores' => [['ticket' => '000 000 000 000 000 021', 'agencia' => 441, 'subagencia' => 1, 'premio' => 'Premio 1']]],
        ])
        ->and($extracto['secciones'][2]['zonas'])->toBe([
            ['zona' => 3, 'ganadores' => [['ticket' => '000 000 000 000 000 012', 'agencia' => 73, 'subagencia' => 5, 'premio' => 'Premio 1']]],
        ]);
});

it('gathers every daily in the final extract of a sorteo that ended without a final', function () {
    $sorteo = sorteoPoceada();
    $lunes = diariaConGanadores($sorteo);
    cargaPoceada($sorteo, ['2026-12-22' => ['000000000000000021']]);
    $martes = diariaPoceada($sorteo, '2026-12-22');
    ganadorDelExtracto($martes, '000000000000000021', 1, 9, 441, 1);
    finalizarParaExtracto($martes, '2026-12-23 10:00:00');

    $extracto = ExtractoPoceada::final($sorteo->refresh());

    expect(ExtractoPoceada::finalDisponible($sorteo))->toBeTrue()
        ->and($extracto['dia'])->toBe('MIÉRCOLES')
        ->and($extracto['fecha'])->toBe('23/12/26')
        ->and($extracto['titulo'])->toBe('EXTRACTO FINAL: POCEADA TEST')
        ->and($extracto['archivo'])->toBe('extracto-final-poceada-2026-12-23.pdf')
        ->and(array_column($extracto['secciones'], 'titulo'))->toBe(['DIARIA DEL LUNES 21/12/26', 'DIARIA DEL MARTES 22/12/26'])
        ->and($extracto['secciones'][0])->toBe(['titulo' => 'DIARIA DEL LUNES 21/12/26'] + ExtractoPoceada::execute($lunes)['secciones'][0]);

    $this->actingAs(User::factory()->create())
        ->get(route('sorteo.extracto-final', $sorteo))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('extracto-final-poceada-2026-12-23.pdf');
});

it('gives the same final extract from the sorteo as from its final', function () {
    $sorteo = sorteoPoceada();
    diariaConGanadores($sorteo);
    $final = finalPoceada($sorteo);
    ganadorDelExtracto($final, '000000000000000012', 1, 3, 73, 5);
    $final = finalizarParaExtracto($final, '2026-12-26 21:00:00');

    expect(ExtractoPoceada::final($sorteo->refresh()))->toBe(ExtractoPoceada::execute($final));
});

it('has no final extract while an instance is pending, without winners, or in padrón', function (Sorteo $sorteo) {
    expect(ExtractoPoceada::finalDisponible($sorteo))->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->get(route('sorteo.extracto-final', $sorteo))
        ->assertNotFound();
})->with([
    'a pending daily' => function () {
        $sorteo = sorteoPoceada();
        diariaConGanadores($sorteo);
        diariaPoceada($sorteo, '2026-12-22');

        return $sorteo;
    },
    'no winners' => function () {
        $sorteo = sorteoPoceada();
        finalizarParaExtracto(diariaPoceada($sorteo, '2026-12-21'), '2026-12-21 21:00:00');

        return $sorteo;
    },
    'no instances' => fn () => sorteoPoceada(),
    'padrón' => function () {
        $instancia = crearSorteo()->instancia;
        $inscripto = Inscripto::where('sorteo_id', $instancia->sorteo_id)->firstOrFail();
        Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => $inscripto->carton_number,
            'premio_instancia_id' => $instancia->premiosInstancia()->firstOrFail()->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
        ]);
        $instancia->update(['estado' => InstanciaStatus::Finalizada]);

        return $instancia->sorteo;
    },
]);

it('downloads the extract as a PDF', function () {
    $diaria = diariaConGanadores(sorteoPoceada());

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.extracto', $diaria))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('extracto-poceada-2026-12-21.pdf');
});

it('has no extract until the instance is finalized with winners, and only in Poceada', function (InstanciaSorteo $instancia) {
    expect(ExtractoPoceada::disponible($instancia))->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.extracto', $instancia))
        ->assertNotFound();
})->with([
    'pending with a winner' => fn () => tap(diariaConGanadores(sorteoPoceada()))->update(['estado' => InstanciaStatus::Pendiente]),
    'finalized without winners' => fn () => finalizarParaExtracto(diariaPoceada(sorteoPoceada(), '2026-12-21'), '2026-12-21 21:00:00'),
    'padrón' => fn () => tap(crearSorteo()->instancia, function (InstanciaSorteo $instancia) {
        $inscripto = Inscripto::where('sorteo_id', $instancia->sorteo_id)->firstOrFail();
        Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => $inscripto->carton_number,
            'premio_instancia_id' => $instancia->premiosInstancia()->firstOrFail()->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
        ]);
        $instancia->update(['estado' => InstanciaStatus::Finalizada]);
    }),
]);

it('asks guests to sign in before downloading', function () {
    $diaria = diariaConGanadores(sorteoPoceada());

    $this->get(route('instancias.extracto', $diaria))->assertRedirect(route('login'));
});

it('always leaves two signature spaces, with the signers of the sorteo or the usual positions', function () {
    $sorteo = sorteoPoceada();
    $sorteo->update(['firmante_1_nombre' => 'Ana Pérez', 'firmante_2_cargo' => 'Jefa de sala']);
    $diaria = diariaConGanadores($sorteo);

    $extracto = ExtractoPoceada::execute($diaria);
    $html = view('pdf.extracto-poceada', [...$extracto, 'logos' => []])->render();

    expect($extracto['firmantes'])->toBe([
        ['nombre' => 'ANA PÉREZ', 'cargo' => 'ESCRIBANO/A'],
        ['nombre' => '', 'cargo' => 'JEFA DE SALA'],
    ])
        ->and($html)->toContain('ANA PÉREZ', 'ESCRIBANO/A', 'JEFA DE SALA', 'ID TICKET GANADOR', '000 000 000 000 000 014', 'LEY N.º 1647-C')
        ->and(substr_count($html, 'class="firmante"'))->toBe(2);
});

it('swaps the signers already saved, so each keeps the position they had and only changes side', function () {
    $conFirmantes = sorteoPoceada();
    $conFirmantes->update(['firmante_1_nombre' => 'Ana Pérez', 'firmante_2_nombre' => 'Luis Gómez', 'firmante_2_cargo' => 'Jefe de sala']);
    $sinFirmantes = sorteoPoceada();
    $migracion = require database_path('migrations/2026_12_17_072418_swap_firmantes_in_sorteos_table.php');
    $firmantes = fn (Sorteo $sorteo): array => $sorteo->refresh()->only(Sorteo::FIRMANTES);

    $migracion->up();

    expect($firmantes($conFirmantes))->toBe([
        'firmante_1_nombre' => 'Luis Gómez',
        'firmante_1_cargo' => 'Jefe de sala',
        'firmante_2_nombre' => 'Ana Pérez',
        'firmante_2_cargo' => null,
    ])
        ->and(array_filter($firmantes($sinFirmantes)))->toBe([])
        ->and(ExtractoPoceada::execute(diariaConGanadores($conFirmantes))['firmantes'])->toBe([
            ['nombre' => 'LUIS GÓMEZ', 'cargo' => 'JEFE DE SALA'],
            ['nombre' => 'ANA PÉREZ', 'cargo' => 'DIRECCIÓN DE QUINIELA'],
        ]);

    $migracion->down();

    expect($firmantes($conFirmantes))->toBe([
        'firmante_1_nombre' => 'Ana Pérez',
        'firmante_1_cargo' => null,
        'firmante_2_nombre' => 'Luis Gómez',
        'firmante_2_cargo' => 'Jefe de sala',
    ]);
});

it('saves the signers with the sorteo', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();

    $this->patch(route('sorteo.update', $sorteo), [
        'nombre' => $sorteo->nombre,
        'firmante_1_nombre' => 'ANA PÉREZ',
        'firmante_1_cargo' => 'DIRECCIÓN DE POCEADA',
        'firmante_2_nombre' => 'LUIS GÓMEZ',
        'firmante_2_cargo' => 'ESCRIBANO/A',
    ])->assertSessionHasNoErrors();

    expect($sorteo->refresh()->only(['firmante_1_nombre', 'firmante_1_cargo', 'firmante_2_nombre', 'firmante_2_cargo']))->toBe([
        'firmante_1_nombre' => 'ANA PÉREZ',
        'firmante_1_cargo' => 'DIRECCIÓN DE POCEADA',
        'firmante_2_nombre' => 'LUIS GÓMEZ',
        'firmante_2_cargo' => 'ESCRIBANO/A',
    ]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => $sorteo->nombre, 'firmante_2_cargo' => str_repeat('A', 101)])
        ->assertSessionHasErrors('firmante_2_cargo');

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Otro nombre'])->assertSessionHasNoErrors();

    expect($sorteo->refresh()->firmante_1_nombre)->toBe('ANA PÉREZ');
});
