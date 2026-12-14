<?php

use App\Actions\Participantes\PrepararListas;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Números de ticket de la lista de la instancia, en el orden en que se sortean.
 *
 * @return array<int, string>
 */
function listaPoceada(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
}

/**
 * @return array<int, int>
 */
function idsDeListaPoceada(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('id')->all();
}

/**
 * Registra el ticket como ganador del primer premio de la instancia y lo saca de su lista, como hace el sorteo.
 */
function ganaTicketPoceada(InstanciaSorteo $instancia, string $idTicket): Ganador
{
    $ticket = TicketPoceada::where('sorteo_id', $instancia->sorteo_id)->where('id_ticket', $idTicket)->firstOrFail();

    ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->where('carton_number', $idTicket)->delete();

    return Ganador::create([
        'instancia_sorteo_id' => $instancia->id,
        'carton_number' => $idTicket,
        'premio_instancia_id' => $instancia->premiosInstancia()->firstOrFail()->id,
        'winning_position' => 1,
        'ticket_poceada_id' => $ticket->id,
    ]);
}

/**
 * Al insertar el ticket dado en una lista, lo reemplaza por otro número, para que la lista no quede en orden.
 */
function desordenarListaAlInsertar(string $idTicket, string $reemplazo): void
{
    if (DB::getDriverName() === 'pgsql') {
        DB::unprepared("CREATE FUNCTION desordenar_lista() RETURNS trigger AS \$\$ BEGIN IF NEW.carton_number = '{$idTicket}' THEN NEW.carton_number := '{$reemplazo}'; END IF; RETURN NEW; END; \$\$ LANGUAGE plpgsql");
        DB::unprepared('CREATE TRIGGER desordenar_lista BEFORE INSERT ON participantes_sorteo FOR EACH ROW EXECUTE FUNCTION desordenar_lista()');

        return;
    }

    DB::unprepared("CREATE TRIGGER desordenar_lista AFTER INSERT ON participantes_sorteo WHEN NEW.carton_number = '{$idTicket}' BEGIN UPDATE participantes_sorteo SET carton_number = '{$reemplazo}' WHERE id = NEW.id; END");
}

/**
 * Hace fallar cualquier inserción en una lista, con un error de la base.
 */
function fallarAlInsertarEnLista(): void
{
    if (DB::getDriverName() === 'pgsql') {
        DB::unprepared("CREATE FUNCTION fallar_lista() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'falla de prueba'; END; \$\$ LANGUAGE plpgsql");
        DB::unprepared('CREATE TRIGGER fallar_lista BEFORE INSERT ON participantes_sorteo FOR EACH ROW EXECUTE FUNCTION fallar_lista()');

        return;
    }

    DB::unprepared("CREATE TRIGGER fallar_lista BEFORE INSERT ON participantes_sorteo BEGIN SELECT RAISE(ABORT, 'falla de prueba'); END");
}

it('builds a daily list with the confirmed tickets of its sale date, ordered by ticket', function () {
    $this->freezeTime();
    $sorteo = sorteoPoceada();
    $confirmada = cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000003', '000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000009']], ImportStatus::PorConfirmar);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria21->update(['import_log_id' => $confirmada->id]);
    ParticipanteSorteo::create(['instancia_sorteo_id' => $diaria21->id, 'carton_number' => '000000000000000007', 'procesado_en' => now()->subDay()]);

    expect(ArmarListaPoceada::execute($diaria21->id))->toBe(2)
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $diaria21->id)->orderBy('id')->pluck('carton_number')->all())
        ->toBe(['000000000000000001', '000000000000000003'])
        ->and($diaria21->refresh()->lista_armada_en)->not->toBeNull()
        ->and($diaria21->lista_armada_en->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($diaria21->import_log_id)->toBeNull()
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $diaria21->id)->get()->map(fn (ParticipanteSorteo $participante): string => $participante->procesado_en->toDateTimeString())->unique()->all())
        ->toBe([now()->toDateTimeString()]);
});

it('builds the final with the confirmed tickets of every daily sale date including daily winners', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000003', '000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    cargaPoceada($sorteo, ['2026-12-23' => ['000000000000000009']], ImportStatus::PorConfirmar);
    cargaPoceada($sorteo, ['2026-12-23' => ['000000000000000008']], ImportStatus::Procesando);
    cargaPoceada($sorteo, ['2026-12-23' => ['000000000000000007']], ImportStatus::Fallida);
    cargaPoceada($sorteo, ['2026-12-23' => ['000000000000000006']], ImportStatus::Descartada);
    $otroSorteo = Sorteo::create(['nombre' => 'Otra Poceada', 'instancias_por_sorteo' => 1, 'is_active' => true, 'modalidad' => ModalidadSorteo::Poceada]);
    cargaPoceada($otroSorteo, ['2026-12-21' => ['000000000000000005']]);

    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria21->id);
    ganaTicketPoceada($diaria21, '000000000000000001');
    $diaria21->update(['estado' => InstanciaStatus::Finalizada]);
    diariaPoceada($sorteo, '2026-12-22')->update(['estado' => InstanciaStatus::Finalizada]);
    diariaPoceada($sorteo, '2026-12-23')->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);

    expect(ArmarListaPoceada::execute($final->id))->toBe(3)
        ->and(listaPoceada($final))->toBe(['000000000000000001', '000000000000000002', '000000000000000003'])
        ->and(listaPoceada($diaria21))->toBe(['000000000000000003'])
        ->and($final->refresh()->lista_armada_en)->not->toBeNull();
});

it('refuses to rebuild a list once the instance has winners', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000003', '000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21', [2]);
    ArmarListaPoceada::execute($diaria21->id);
    ganaTicketPoceada($diaria21, '000000000000000001');
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000004']]);
    $diaria21->update(['lista_armada_en' => null]);

    expect(fn () => ArmarListaPoceada::execute($diaria21->id))
        ->toThrow(RuntimeException::class, 'La instancia ya tiene ganadores: su lista no se vuelve a armar.')
        ->and(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(0)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000003'])
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull();
});

it('refuses to rebuild the list of a finished instance', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria21->update(['estado' => InstanciaStatus::Finalizada]);

    expect(fn () => ArmarListaPoceada::execute($diaria21->id))
        ->toThrow(RuntimeException::class, 'La instancia ya finalizó: no se puede volver a armar su lista.')
        ->and(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(0)
        ->and(listaPoceada($diaria21))->toBe([])
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull();
});

it('rolls back a list that does not come out ordered by ticket', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000003', '000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria21->id);
    $diaria21->update(['lista_armada_en' => null]);
    desordenarListaAlInsertar('000000000000000001', '000000000000000009');

    expect(fn () => ArmarListaPoceada::execute($diaria21->id))
        ->toThrow(RuntimeException::class, 'La lista no quedó ordenada por número de ticket.')
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000003'])
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull();
});

it('records why a list failed, reports it and keeps building the others', function () {
    Exceptions::fake();
    Log::spy();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000003', '000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    desordenarListaAlInsertar('000000000000000001', '000000000000000009');

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and(listaPoceada($diaria21))->toBe([])
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull()
        ->and($diaria21->lista_error)->toBe('No se pudo preparar la lista. La lista no quedó ordenada por número de ticket.')
        ->and(listaPoceada($diaria22))->toBe(['000000000000000002'])
        ->and($diaria22->refresh()->lista_armada_en)->not->toBeNull()
        ->and($diaria22->lista_error)->toBeNull();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'La lista no quedó ordenada por número de ticket.');
    Log::shouldHaveReceived('error')
        ->once()
        ->with("No se pudo preparar la lista de la instancia {$diaria21->id}", ['message' => 'La lista no quedó ordenada por número de ticket.']);
});

it('keeps technical details out of the recorded list error', function () {
    Exceptions::fake();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    fallarAlInsertarEnLista();

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull()
        ->and($diaria21->lista_error)->toBe('No se pudo preparar la lista. Vuelve a intentarlo con "Preparar lista".');

    Exceptions::assertReported(QueryException::class);
});

it('clears the list error once the list is built', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria21->update(['lista_error' => 'No se pudo preparar la lista.']);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and($diaria21->refresh()->lista_armada_en)->not->toBeNull()
        ->and($diaria21->lista_error)->toBeNull();
});

it('builds the final only when no daily is pending', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000003', '000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    $final = finalPoceada($sorteo);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(2)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000003'])
        ->and(listaPoceada($diaria22))->toBe(['000000000000000002'])
        ->and(listaPoceada($final))->toBe([])
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    $diaria21->update(['estado' => InstanciaStatus::Finalizada]);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $final->id))->toBe(0)
        ->and(listaPoceada($final))->toBe([])
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    $diaria22->update(['estado' => InstanciaStatus::Finalizada]);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and(listaPoceada($final))->toBe(['000000000000000001', '000000000000000002', '000000000000000003'])
        ->and($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0);
});

it('rebuilds only the lists marked as outdated', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    ArmarListaPoceada::pendientes($sorteo->id);
    $idsDiaria22 = idsDeListaPoceada($diaria22);

    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000004'], '2026-12-22' => ['000000000000000005']]);
    $diaria21->update(['lista_armada_en' => null]);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000004'])
        ->and(listaPoceada($diaria22))->toBe(['000000000000000002'])
        ->and(idsDeListaPoceada($diaria22))->toBe($idsDiaria22);
});

it('does not rebuild a single instance on request while its list is up to date', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000001'],
        '2026-12-22' => ['000000000000000002'],
    ]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $otroSorteo = Sorteo::create(['nombre' => 'Otra Poceada', 'instancias_por_sorteo' => 1, 'is_active' => true, 'modalidad' => ModalidadSorteo::Poceada]);
    $ajena = diariaPoceada($otroSorteo, '2026-12-21');
    ArmarListaPoceada::pendientes($sorteo->id);
    $idsDiaria22 = idsDeListaPoceada($diaria22);

    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000004'], '2026-12-22' => ['000000000000000005']]);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(0)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001']);

    // Con la lista desactualizada (como la deja confirmar un archivo) o con un armado fallido, sí se arma.
    $diaria21->update(['lista_armada_en' => null]);
    $diaria22->update(['lista_error' => ArmarListaPoceada::LISTA_FALLIDA]);

    expect(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(1)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000004'])
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $diaria22->id))->toBe(1)
        ->and(listaPoceada($diaria22))->toBe(['000000000000000002', '000000000000000005'])
        ->and($diaria22->refresh()->lista_error)->toBeNull();

    $idsDiaria22 = idsDeListaPoceada($diaria22);

    expect(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(0)
        ->and(idsDeListaPoceada($diaria22))->toBe($idsDiaria22)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $ajena->id))->toBe(0)
        ->and($ajena->refresh()->lista_armada_en)->toBeNull();
});

it('waits while an import is processing or waiting for confirmation', function (ImportStatus $estado) {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    cargaPoceada($sorteo, ['2026-12-22' => ['000000000000000002']], $estado);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and(ArmarListaPoceada::pendientes($sorteo->id, $diaria21->id))->toBe(0)
        ->and(PrepararListas::execute($sorteo->id))->toBe(0)
        ->and(listaPoceada($diaria21))->toBe([])
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull();
})->with([
    'en proceso' => [ImportStatus::Procesando],
    'por confirmar' => [ImportStatus::PorConfirmar],
]);

it('builds an empty list for a daily without confirmed tickets', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and(listaPoceada($diaria22))->toBe([])
        ->and($diaria22->refresh()->lista_armada_en)->not->toBeNull();
});

it('prepares Poceada lists through the sorteo job', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');

    expect(PrepararListas::execute($sorteo->id))->toBe(1)
        ->and(listaPoceada($diaria21))->toBe(['000000000000000001']);

    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000004']]);
    (new PrepararListasDeSorteo($sorteo->id))->handle();
    (new PrepararListasDeSorteo($sorteo->id, $diaria21->id))->handle();

    // Al día: ni el armado del sorteo ni el pedido de la instancia la vuelven a armar
    expect(listaPoceada($diaria21))->toBe(['000000000000000001']);

    $diaria21->update(['lista_armada_en' => null]);
    (new PrepararListasDeSorteo($sorteo->id, $diaria21->id))->handle();

    expect(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000004']);
});

it('queues the list of a Poceada instance from the prepare button', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria21->update(['lista_error' => 'No se pudo preparar la lista.']);

    expect(ReglasDeModalidad::armarLista($diaria21))->toBe([
        'status' => 'success',
        'count' => null,
        'message' => 'Se está preparando la lista de la instancia.',
    ]);

    expect($diaria21->refresh()->lista_error)->toBeNull();
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === $diaria21->id);
});

it('prepares the list when the prepare button is pressed', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000002', '000000000000000001']]);
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');

    $this->post(route('instancias.clean', $diaria21))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Se está preparando la lista de la instancia.');

    expect(listaPoceada($diaria21))->toBe(['000000000000000001', '000000000000000002']);
});

it('gives the list job more time than its own timeout before retrying it', function () {
    expect((new PrepararListasDeSorteo(1))->timeout)->toBe(600)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan(600);
});
