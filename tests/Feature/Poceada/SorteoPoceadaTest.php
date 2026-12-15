<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Participantes\PrepararListas;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Actions\Sorteo\VerificarSorteoPosible;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Contracts\Queue\Queue as ConexionDeCola;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Número de ticket de 18 cifras, con ceros a la izquierda.
 */
function idTicket(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Carga con el desglose por fecha y el SHA-256 que tiene una carga real.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function cargaParaSortear(Sorteo $sorteo, array $ticketsPorFecha, ImportStatus $estado = ImportStatus::Completada): ImportLog
{
    $carga = cargaPoceada($sorteo, $ticketsPorFecha, $estado);
    $carga->update(['resumen' => ['por_fecha' => array_map('count', $ticketsPorFecha)], 'sha256' => hash('sha256', "carga {$carga->id}")]);

    return $carga->refresh();
}

/**
 * Tickets de la lista de la instancia, en el orden en que se sortean.
 *
 * @return array<int, string>
 */
function ticketsEnLista(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
}

it('draws a daily and registers the ticket as winner', function () {
    $usuario = User::factory()->create();
    $this->actingAs($usuario);
    $sorteo = sorteoPoceada();
    $primera = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(3), idTicket(1)]]);
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(7)]], ImportStatus::Descartada);
    $segunda = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(2)], '2026-12-22' => [idTicket(4)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    fijarIndiceSorteado(1);

    VerificarSorteoPosible::execute($diaria->refresh());
    $resultado = sortear($diaria);

    $ganador = Ganador::sole();
    $auditoria = SorteoAudit::sole();

    expect($resultado['carton_number'])->toBe('000000000000000002')
        ->and($ganador->inscripto_id)->toBeNull()
        ->and($ganador->ticketPoceada->id_ticket)->toBe('000000000000000002')
        ->and($ganador->ticketPoceada->import_log_id)->toBe($segunda->id)
        ->and($ganador->carton_number)->toBe('000000000000000002')
        ->and($ganador->premio_instancia_id)->toBe($diaria->premiosInstancia()->sole()->id)
        ->and($ganador->winning_position)->toBe(1)
        ->and($ganador->user_id)->toBe($usuario->id)
        ->and($auditoria->snapshot_data)->toMatchArray(['modalidad' => 'poceada', 'tipo_instancia' => 'diaria', 'fecha_venta' => '2026-12-21'])
        ->and($auditoria->snapshot_data['importaciones'][0])->toHaveKeys(['id', 'archivo', 'sha256'])
        ->and($auditoria->snapshot_data['importaciones'])->toBe([
            ['id' => $primera->id, 'archivo' => 'AQP.txt', 'sha256' => $primera->sha256],
            ['id' => $segunda->id, 'archivo' => 'AQP.txt', 'sha256' => $segunda->sha256],
        ])
        ->and($auditoria->snapshot_data)->not->toHaveKey('import_log_id')
        ->and($auditoria->snapshot_data['ganadores_ids'])->toBe([$ganador->id])
        ->and(ticketsEnLista($diaria))->toBe([idTicket(1), idTicket(3)])
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('refuses to draw while an import waits for confirmation', function (ImportStatus $estado) {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    cargaParaSortear($sorteo, ['2026-12-22' => [idTicket(3)]], $estado);
    $mensaje = 'Hay un archivo de la Poceada en proceso o sin confirmar. Confírmalo o descártalo antes de sortear.';

    expect(fn () => VerificarSorteoPosible::execute($diaria->refresh()))->toThrow(new Exception($mensaje))
        ->and(fn () => sortear($diaria))->toThrow(new Exception($mensaje))
        ->and(Ganador::count())->toBe(0)
        ->and(SorteoAudit::count())->toBe(0)
        ->and(ticketsEnLista($diaria))->toBe([idTicket(1), idTicket(2)]);
})->with([
    'en proceso' => [ImportStatus::Procesando],
    'por confirmar' => [ImportStatus::PorConfirmar],
]);

it('refuses to draw an outdated list', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    ConfirmarImportacionPoceada::execute(cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(3)]], ImportStatus::PorConfirmar));
    $mensaje = 'La lista de la instancia está desactualizada: prepárala de nuevo.';

    expect($diaria->refresh()->lista_armada_en)->toBeNull()
        ->and(fn () => VerificarSorteoPosible::execute($diaria))->toThrow(new Exception($mensaje))
        ->and(fn () => sortear($diaria))->toThrow(new Exception($mensaje))
        ->and(Ganador::count())->toBe(0);

    ArmarListaPoceada::execute($diaria->id);
    fijarIndiceSorteado(2);

    expect(sortear($diaria)['carton_number'])->toBe(idTicket(3));
});

it('refuses to draw a daily whose file was discarded after building its list', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $carga = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);

    DescartarImportacionPoceada::execute($carga);

    expect($diaria->refresh()->lista_armada_en)->toBeNull()
        ->and(ticketsEnLista($diaria))->toBe([idTicket(1), idTicket(2)])
        ->and(fn () => sortear($diaria))->toThrow(new Exception('La lista de la instancia está desactualizada: prepárala de nuevo.'))
        ->and(Ganador::count())->toBe(0);

    PrepararListas::execute($sorteo->id);

    expect(ticketsEnLista($diaria))->toBe([])
        ->and(fn () => sortear($diaria))->toThrow(new Exception('No hay participantes habilitados para este sorteo. Ejecute la limpieza primero.'));
});

it('keeps padron winners excluded across instances and Poceada winners only inside their instance', function () {
    fijarIndiceSorteado(0);

    $padron = crearSorteo(cartones: ['1001', '1002']);
    $otraInstancia = InstanciaSorteo::create([
        'sorteo_id' => $padron->sorteo->id,
        'nombre' => 'Instancia 2',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    PremioInstancia::create(['instancia_sorteo_id' => $otraInstancia->id, 'premio_id' => $padron->premios[0]->premio_id, 'posicion' => 1, 'cantidad' => 1]);
    CleanParticipantesAction::execute($padron->instancia->id);
    CleanParticipantesAction::execute($otraInstancia->id);

    expect(sortear($padron->instancia)['carton_number'])->toBe('1001')
        ->and(ReglasDeModalidad::cartonesExcluidos($otraInstancia, $padron->sorteo)->all())->toBe(['1001'])
        ->and(sortear($otraInstancia)['carton_number'])->toBe('1002');

    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21', [2]);
    $final = finalPoceada($sorteo);
    ArmarListaPoceada::execute($diaria->id);

    expect(sortear($diaria)['carton_number'])->toBe(idTicket(1))
        ->and(ReglasDeModalidad::cartonesExcluidos($diaria, $sorteo)->all())->toBe([idTicket(1)]);

    ParticipanteSorteo::create(['instancia_sorteo_id' => $diaria->id, 'carton_number' => idTicket(1), 'procesado_en' => now()]);

    expect(sortear($diaria)['carton_number'])->toBe(idTicket(2))
        ->and(SorteoAudit::latest('id')->first()->participants_pool_size)->toBe(1)
        ->and(ticketsEnLista($diaria))->toBe([])
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    ArmarListaPoceada::execute($final->id);

    expect(ReglasDeModalidad::cartonesExcluidos($final, $sorteo)->all())->toBe([])
        ->and(sortear($final)['carton_number'])->toBe(idTicket(1))
        ->and(Ganador::where('carton_number', idTicket(1))->count())->toBe(2);
});

it('refuses to register a ticket that is not in a confirmed file', function () {
    Log::spy();
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)]]);
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(2)]], ImportStatus::Fallida);
    $otroSorteo = sorteoPoceada();
    cargaParaSortear($otroSorteo, ['2026-12-21' => [idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    ParticipanteSorteo::create(['instancia_sorteo_id' => $diaria->id, 'carton_number' => idTicket(2), 'procesado_en' => now()]);
    fijarIndiceSorteado(1);

    expect(fn () => sortear($diaria))->toThrow(new Exception('Inconsistencia: el ticket ganador (000000000000000002) no figura en un archivo confirmado.'))
        ->and(Ganador::count())->toBe(0)
        ->and(SorteoAudit::count())->toBe(0)
        ->and(ticketsEnLista($diaria))->toBe([idTicket(1), idTicket(2)]);

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $mensaje): bool => str_contains($mensaje, idTicket(2)));
});

it('audits the final with its type, without a sale date and with the sale dates of its list', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)]]);
    diariaPoceada($sorteo, '2026-12-21')->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);
    ArmarListaPoceada::execute($final->id);

    sortear($final);

    expect(SorteoAudit::sole()->snapshot_data)->toMatchArray([
        'modalidad' => 'poceada',
        'tipo_instancia' => 'final',
        'fecha_venta' => null,
        'fechas_de_venta' => ['2026-12-21'],
        'importaciones' => [['id' => $carga->id, 'archivo' => 'AQP.txt', 'sha256' => $carga->sha256]],
    ]);
});

it('audits only the files that built the list, with the time it was built', function () {
    $this->travelTo(Carbon::parse('2026-12-21 22:00:00'));
    $sorteo = sorteoPoceada();
    $primera = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2), idTicket(3)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21', [1, 1]);
    PrepararListas::execute($sorteo->id);
    fijarIndiceSorteado(0);

    sortear($diaria);

    $this->travelTo(Carbon::parse('2026-12-21 22:30:00'));
    $segunda = cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(4)]], ImportStatus::PorConfirmar);
    ConfirmarImportacionPoceada::execute($segunda, ['2026-12-21']);

    expect($segunda->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($diaria->refresh()->lista_armada_en->toDateTimeString())->toBe('2026-12-21 22:00:00')
        ->and(ticketsEnLista($diaria))->toBe([idTicket(2), idTicket(3)]);

    sortear($diaria);

    [$antes, $despues] = SorteoAudit::query()->orderBy('id')->get()->all();
    $primeraEnAuditoria = [['id' => $primera->id, 'archivo' => 'AQP.txt', 'sha256' => $primera->sha256]];

    expect($antes->snapshot_data['importaciones'])->toBe($primeraEnAuditoria)
        ->and($antes->snapshot_data['lista_armada_en'])->toBe('2026-12-21T22:00:00-03:00')
        ->and($despues->snapshot_data['importaciones'])->toBe($primeraEnAuditoria)
        ->and($despues->snapshot_data['lista_armada_en'])->toBe('2026-12-21T22:00:00-03:00')
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('tells why the prepare button would not build the list', function (Closure $preparar, string $mensaje) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)], '2026-12-22' => [idTicket(2)]]);
    $instancia = $preparar($sorteo);

    expect(fn () => ReglasDeModalidad::armarLista($instancia->refresh()))->toThrow(new Exception($mensaje));

    Queue::assertNotPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->instanciaId === $instancia->id);
})->with([
    'instancia finalizada' => [
        function (Sorteo $sorteo): InstanciaSorteo {
            $diaria = diariaPoceada($sorteo, '2026-12-21');
            $diaria->update(['estado' => InstanciaStatus::Finalizada]);

            return $diaria;
        },
        'La instancia ya finalizó: no se puede volver a armar su lista.',
    ],
    'instancia con ganadores' => [
        function (Sorteo $sorteo): InstanciaSorteo {
            $diaria = diariaPoceada($sorteo, '2026-12-21', [2]);
            Ganador::create([
                'instancia_sorteo_id' => $diaria->id,
                'carton_number' => idTicket(1),
                'premio_instancia_id' => $diaria->premiosInstancia()->sole()->id,
                'winning_position' => 1,
                'ticket_poceada_id' => TicketPoceada::where('id_ticket', idTicket(1))->value('id'),
            ]);

            return $diaria;
        },
        'La instancia ya tiene ganadores: su lista no se vuelve a armar.',
    ],
    'final con diarias pendientes' => [
        function (Sorteo $sorteo): InstanciaSorteo {
            diariaPoceada($sorteo, '2026-12-22');
            diariaPoceada($sorteo, '2026-12-21');

            return finalPoceada($sorteo);
        },
        'La final se sortea después de todas las diarias. Falta sortear: Sorteo diario 2026-12-21, Sorteo diario 2026-12-22.',
    ],
    'archivo sin confirmar' => [
        function (Sorteo $sorteo): InstanciaSorteo {
            cargaParaSortear($sorteo, ['2026-12-23' => [idTicket(3)]], ImportStatus::PorConfirmar);

            return diariaPoceada($sorteo, '2026-12-21');
        },
        'Hay un archivo de la Poceada en proceso o sin confirmar. Confírmalo o descártalo antes de sortear.',
    ],
]);

it('refuses to build a Poceada list for an instance it cannot filter', function () {
    $padron = crearSorteo();
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)]]);
    $sinFecha = instanciaPoceadaConPremios($sorteo, TipoInstancia::Diaria, null, 'Diaria sin fecha', [1]);

    expect(fn () => ArmarListaPoceada::execute($padron->instancia->id))
        ->toThrow(new RuntimeException('La instancia no es de un sorteo de modalidad Estímulo Poceada.'))
        ->and(fn () => ArmarListaPoceada::execute($sinFecha->id))
        ->toThrow(new RuntimeException('La diaria no tiene fecha de venta: no se puede armar su lista.'))
        ->and(ticketsEnLista($padron->instancia))->toBe([])
        ->and(ticketsEnLista($sinFecha))->toBe([])
        ->and($sinFecha->refresh()->lista_armada_en)->toBeNull();
});

it('lets a daily winner win again in the final', function () {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)], '2026-12-22' => [idTicket(3)]]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    PrepararListas::execute($sorteo->id);

    fijarIndiceSorteado(1);
    expect(sortear($diaria21)['carton_number'])->toBe(idTicket(2));

    fijarIndiceSorteado(0);
    expect(sortear($diaria22)['carton_number'])->toBe(idTicket(3));

    PrepararListas::execute($sorteo->id);
    fijarIndiceSorteado(1);

    expect(ticketsEnLista($final))->toBe([idTicket(1), idTicket(2), idTicket(3)])
        ->and(sortear($final)['carton_number'])->toBe(idTicket(2))
        ->and(Ganador::where('carton_number', idTicket(2))->orderBy('id')->pluck('instancia_sorteo_id')->all())->toBe([$diaria21->id, $final->id])
        ->and(Ganador::where('carton_number', idTicket(2))->distinct()->pluck('ticket_poceada_id')->all())->toHaveCount(1)
        ->and(SorteoAudit::latest('id')->first()->snapshot_data)->toMatchArray(['tipo_instancia' => 'final', 'fecha_venta' => null])
        ->and($final->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('never gives two prizes of the final to the same ticket', function () {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)], '2026-12-22' => [idTicket(3), idTicket(4)]]);
    diariaPoceada($sorteo, '2026-12-21')->update(['estado' => InstanciaStatus::Finalizada]);
    diariaPoceada($sorteo, '2026-12-22')->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo, [1, 3]);
    PrepararListas::execute($sorteo->id);

    $ganadores = collect(range(1, 4))->map(fn (): string => sortear($final)['carton_number']);

    expect($ganadores->unique())->toHaveCount(4)
        ->and($ganadores->sort()->values()->all())->toBe([idTicket(1), idTicket(2), idTicket(3), idTicket(4)])
        ->and(Ganador::where('instancia_sorteo_id', $final->id)->orderBy('id')->pluck('winning_position')->all())->toBe([2, 2, 2, 1])
        ->and($final->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(ticketsEnLista($final))->toBe([])
        ->and(fn () => sortear($final))->toThrow(new Exception('Esta instancia de sorteo ya ha finalizado.'));
});

it('refuses the final while a daily is pending', function () {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)], '2026-12-22' => [idTicket(2)]]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    PrepararListas::execute($sorteo->id);
    ArmarListaPoceada::execute($final->id);
    $faltanLasDos = 'La final se sortea después de todas las diarias. Falta sortear: Sorteo diario 2026-12-21, Sorteo diario 2026-12-22.';

    expect(fn () => VerificarSorteoPosible::execute($final->refresh()))->toThrow(new Exception($faltanLasDos))
        ->and(fn () => sortear($final))->toThrow(new Exception($faltanLasDos));

    sortear($diaria21);

    expect(fn () => sortear($final))->toThrow(new Exception('La final se sortea después de todas las diarias. Falta sortear: Sorteo diario 2026-12-22.'))
        ->and(Ganador::where('instancia_sorteo_id', $final->id)->count())->toBe(0)
        ->and(ticketsEnLista($final))->toBe([idTicket(1), idTicket(2)]);

    sortear($diaria22);

    expect(sortear($final)['status'])->toBe('success');
});

it('builds the final list after confirming the last import with no daily pending', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)]], ImportStatus::PorConfirmar));

    expect(ticketsEnLista($diaria21))->toBe([idTicket(1)])
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    sortear($diaria21);
    ConfirmarImportacionPoceada::execute(cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(2), idTicket(3)]], ImportStatus::PorConfirmar), ['2026-12-21']);

    expect($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(ticketsEnLista($final))->toBe([idTicket(1), idTicket(2), idTicket(3)])
        ->and(sortear($final)['status'])->toBe('success');
});

it('builds the final list once the last daily is drawn', function () {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)], '2026-12-22' => [idTicket(3)]]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21', [1, 1]);
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    PrepararListas::execute($sorteo->id);

    sortear($diaria22);
    sortear($diaria21);

    expect($diaria21->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    sortear($diaria21);

    expect($diaria21->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(ticketsEnLista($final))->toBe([idTicket(1), idTicket(2), idTicket(3)])
        ->and(sortear($final)['status'])->toBe('success');
});

it('queues the lists of a Poceada sorteo only when one of its instances finishes', function () {
    Queue::fake();
    $padron = crearSorteo();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');

    $padron->instancia->update(['estado' => InstanciaStatus::Finalizada]);
    $diaria->update(['nombre' => 'Lunes 21']);

    Queue::assertNothingPushed();

    $diaria->update(['estado' => InstanciaStatus::Finalizada]);
    $diaria->update(['nombre' => 'Lunes 21 de diciembre']);
    $diaria->update(['estado' => InstanciaStatus::Pendiente]);

    Queue::assertPushed(PrepararListasDeSorteo::class, 1);
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null);
});

it('keeps a committed draw when the follow-up list job cannot be queued', function () {
    Exceptions::fake();
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);
    ArmarListaPoceada::execute($diaria->id);
    $falla = new RuntimeException('La cola no responde.');
    $conexion = Mockery::mock(ConexionDeCola::class);
    $conexion->shouldReceive('push')->andThrow($falla);
    Queue::shouldReceive('connection')->andReturn($conexion);

    $resultado = sortear($diaria);

    expect($resultado['status'])->toBe('success')
        ->and($resultado['carton_number'])->toBe(idTicket(1))
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(Ganador::where('instancia_sorteo_id', $diaria->id)->count())->toBe(1)
        ->and(SorteoAudit::count())->toBe(1)
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e === $falla);
});

it('builds the waiting lists after discarding an unfinished import', function (ImportStatus $estado) {
    $sorteo = sorteoPoceada();
    cargaParaSortear($sorteo, ['2026-12-21' => [idTicket(1), idTicket(2)]]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);
    PrepararListas::execute($sorteo->id);
    $sinTerminar = cargaParaSortear($sorteo, ['2026-12-22' => [idTicket(3)]], $estado);
    $diaria->update(['estado' => InstanciaStatus::Finalizada]);

    expect($final->refresh()->lista_armada_en)->toBeNull();

    DescartarImportacionPoceada::execute($sinTerminar);

    expect($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(ticketsEnLista($final))->toBe([idTicket(1), idTicket(2)])
        ->and(sortear($final)['status'])->toBe('success');
})->with([
    'en proceso' => [ImportStatus::Procesando],
    'por confirmar' => [ImportStatus::PorConfirmar],
]);
