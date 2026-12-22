<?php

use App\Actions\Instancia\UpdateInstancia;
use App\Actions\Instancia\VerificarTipoYFechaDeVenta;
use App\Actions\Participantes\PrepararListas;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Poceada\ResumenImportacionPoceada;
use App\Actions\Sorteo\DetalleSorteo;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Número de ticket de 18 cifras, con ceros a la izquierda.
 */
function ticketDePromocion(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Carga con el desglose por fecha y el SHA-256 que tiene una carga real.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function cargaDePromocion(Sorteo $sorteo, array $ticketsPorFecha, ImportStatus $estado = ImportStatus::Completada): ImportLog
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
function listaDePromocion(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
}

/**
 * Si el ticket figura en la lista de alguna instancia.
 */
function estaEnAlgunaLista(string $idTicket): bool
{
    return ParticipanteSorteo::where('carton_number', $idTicket)->exists();
}

/**
 * Aviso de cada fecha de venta de la carga, como lo arma el desglose del panel.
 *
 * @return array<string, string>
 */
function avisosDeCarga(Sorteo $sorteo, ImportLog $carga): array
{
    $resumen = collect(ResumenImportacionPoceada::execute($sorteo))->firstWhere('id', $carga->id);

    return collect($resumen['fechas'])->pluck('aviso', 'fecha')->all();
}

/**
 * Datos de una diaria para crearla o editarla desde el panel, para sortear hoy.
 *
 * @return array{nombre: string, fecha_ejecucion: string, tipo: string, fecha_venta: string}
 */
function datosDeDiaria(string $fechaVenta): array
{
    return [
        'nombre' => "Diaria {$fechaVenta}",
        'fecha_ejecucion' => now()->format('Y-m-d\TH:i'),
        'tipo' => TipoInstancia::Diaria->value,
        'fecha_venta' => $fechaVenta,
    ];
}

function darPremioALaDiaria(InstanciaSorteo $instancia): void
{
    PremioInstancia::create([
        'instancia_sorteo_id' => $instancia->id,
        'premio_id' => Premio::create(['nombre' => "Premio {$instancia->nombre}"])->id,
        'posicion' => 1,
        'cantidad' => 1,
    ]);
}

it('leaves out of the final the tickets sold on a day without a daily', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    diariaPoceada($sorteo, '2026-12-14');
    diariaPoceada($sorteo, '2026-12-15');
    $final = finalPoceada($sorteo);
    $carga = cargaDePromocion($sorteo, [
        '2026-12-12' => [ticketDePromocion(1), ticketDePromocion(2)],
        '2026-12-13' => [ticketDePromocion(4), ticketDePromocion(3)],
    ]);

    PrepararListas::execute($sorteo->id);

    // Armada a mano con diarias pendientes (en uso real espera a que terminen): solo importa qué tickets filtra.
    expect(ArmarListaPoceada::execute($final->id))->toBe(2)
        ->and(listaDePromocion($final))->toBe([ticketDePromocion(3), ticketDePromocion(4)])
        ->and(listaDePromocion($diaria13))->toBe([ticketDePromocion(3), ticketDePromocion(4)])
        ->and(estaEnAlgunaLista(ticketDePromocion(1)))->toBeFalse()
        ->and(estaEnAlgunaLista(ticketDePromocion(2)))->toBeFalse()
        ->and(avisosDeCarga($sorteo, $carga))->toBe(['2026-12-12' => 'fuera_de_promocion', '2026-12-13' => 'diaria_pendiente']);
});

it('leaves out the tickets of a day without a daily in the middle of the promotion', function () {
    $sorteo = sorteoPoceada();
    $diarias = collect(['2026-12-23', '2026-12-24', '2026-12-26'])->map(fn (string $fecha): InstanciaSorteo => diariaPoceada($sorteo, $fecha));
    $final = finalPoceada($sorteo);
    cargaDePromocion($sorteo, [
        '2026-12-23' => [ticketDePromocion(1)],
        '2026-12-24' => [ticketDePromocion(2)],
        '2026-12-25' => [ticketDePromocion(3), ticketDePromocion(4)],
        '2026-12-26' => [ticketDePromocion(5)],
    ]);

    PrepararListas::execute($sorteo->id);
    InstanciaSorteo::query()->whereKey($diarias->pluck('id'))->update(['estado' => InstanciaStatus::Finalizada]);
    PrepararListas::execute($sorteo->id);

    expect($diarias->map(fn (InstanciaSorteo $diaria): array => listaDePromocion($diaria))->all())
        ->toBe([[ticketDePromocion(1)], [ticketDePromocion(2)], [ticketDePromocion(5)]])
        ->and(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2), ticketDePromocion(5)])
        ->and(estaEnAlgunaLista(ticketDePromocion(3)))->toBeFalse()
        ->and(estaEnAlgunaLista(ticketDePromocion(4)))->toBeFalse()
        ->and(collect(DetalleSorteo::execute($sorteo)['instancias'])->firstWhere('id', $final->id))
        ->toMatchArray(['participantes' => 3, 'paso' => 'lista', 'lista_al_dia' => true]);
});

it('builds an empty final when the sorteo has no daily', function () {
    $sorteo = sorteoPoceada();
    $final = finalPoceada($sorteo);
    cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]]);

    expect(ArmarListaPoceada::execute($final->id))->toBe(0)
        ->and(listaDePromocion($final))->toBe([])
        ->and($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(collect(DetalleSorteo::execute($sorteo)['instancias'])->firstWhere('id', $final->id))
        ->toMatchArray(['participantes' => 0, 'paso' => 'sin_tickets']);
});

it('applies the sale dates of the dailies to the tickets read from a file', function () {
    Storage::fake('local');
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);

    $import = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => ticketDePromocion(1), 'fecha' => '12122026']),
        lineaPoceada(['id_ticket' => ticketDePromocion(2), 'fecha' => '13122026']),
    ]), $sorteo)->refresh();

    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and(avisosDeCarga($sorteo, $import))->toBe(['2026-12-12' => 'fuera_de_promocion', '2026-12-13' => 'diaria_pendiente']);

    ConfirmarImportacionPoceada::execute($import);

    expect(listaDePromocion($diaria13))->toBe([ticketDePromocion(2)]);

    sortear($diaria13);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(2)])
        ->and(estaEnAlgunaLista(ticketDePromocion(1)))->toBeFalse();
});

it('lets a late ticket of a drawn daily play only in the final', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $diaria14 = diariaPoceada($sorteo, '2026-12-14');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]], ImportStatus::PorConfirmar));
    sortear($diaria13);
    $archivo14 = cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(2)], '2026-12-14' => [ticketDePromocion(3)]], ImportStatus::PorConfirmar);

    expect(avisosDeCarga($sorteo, $archivo14))->toBe(['2026-12-13' => 'diaria_sorteada', '2026-12-14' => 'diaria_pendiente']);

    ConfirmarImportacionPoceada::execute($archivo14, ['2026-12-13']);

    expect(listaDePromocion($diaria13))->toBe([])
        ->and(listaDePromocion($diaria14))->toBe([ticketDePromocion(3)])
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    sortear($diaria14);

    expect($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2), ticketDePromocion(3)]);
});

it('discards on confirmation the late tickets of a drawn daily and keeps the rest of the file', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $diaria14 = diariaPoceada($sorteo, '2026-12-14');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]], ImportStatus::PorConfirmar));
    sortear($diaria13);
    $archivo14 = cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(2), ticketDePromocion(4)], '2026-12-14' => [ticketDePromocion(3)]], ImportStatus::PorConfirmar);
    $archivo14->tickets()->update(['localidad' => 'FONTANA']);

    ConfirmarImportacionPoceada::execute($archivo14, ['2026-12-13'], true);

    $resumen = collect(ResumenImportacionPoceada::execute($sorteo))->firstWhere('id', $archivo14->id);
    expect($archivo14->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($archivo14->fechas_descartadas)->toBe(['2026-12-13'])
        ->and($archivo14->tickets()->pluck('id_ticket')->all())->toBe([ticketDePromocion(3)])
        ->and($archivo14->ticketsDescartados()->orderBy('linea')->get(['id_ticket', 'fecha_venta', 'linea', 'sorteo_id', 'localidad'])->map(fn ($ticket) => [$ticket->id_ticket, $ticket->fecha_venta->format('Y-m-d'), $ticket->linea, $ticket->sorteo_id, $ticket->localidad])->all())
        ->toBe([[ticketDePromocion(2), '2026-12-13', 1, $sorteo->id, 'FONTANA'], [ticketDePromocion(4), '2026-12-13', 2, $sorteo->id, 'FONTANA']])
        ->and(collect($resumen['fechas'])->pluck('descartados', 'fecha')->all())->toBe(['2026-12-13' => true, '2026-12-14' => false])
        ->and($resumen['descartados_al_confirmar'])->toBe([
            ['ticket' => ticketDePromocion(2), 'fecha' => '2026-12-13', 'linea' => 1],
            ['ticket' => ticketDePromocion(4), 'fecha' => '2026-12-13', 'linea' => 2],
        ])
        ->and(listaDePromocion($diaria14))->toBe([ticketDePromocion(3)]);

    sortear($diaria14);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(3)]);
});

it('accepts again in a later file a ticket discarded on confirmation', function () {
    Storage::fake('local');
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    InstanciaSorteo::query()->whereKey($diaria13->id)->update(['estado' => InstanciaStatus::Finalizada]);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]], ImportStatus::PorConfirmar), ['2026-12-13'], true);

    $carga = ImportarArchivoPoceada::execute(archivoPoceada([lineaPoceada(['id_ticket' => ticketDePromocion(1), 'fecha' => '13122026'])]), $sorteo)->refresh();

    expect($carga->resumen['repetidos'] ?? 0)->toBe(0)
        ->and($carga->tickets()->pluck('id_ticket')->all())->toBe([ticketDePromocion(1)]);
});

it('refuses to confirm when the drawn dailies of the file changed since they were shown', function (array $vistas, bool $sorteadaAlConfirmar) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $carga = cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)], '2026-12-14' => [ticketDePromocion(2)]], ImportStatus::PorConfirmar);

    if ($sorteadaAlConfirmar) {
        InstanciaSorteo::query()->whereKey($diaria13->id)->update(['estado' => InstanciaStatus::Finalizada]);
    }

    expect(fn () => ConfirmarImportacionPoceada::execute($carga, $vistas, true))
        ->toThrow(ValidationException::class, ConfirmarImportacionPoceada::DIARIAS_CAMBIARON);

    expect($carga->refresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and($carga->fechas_descartadas)->toBeNull()
        ->and($carga->tickets()->count())->toBe(2);
    Queue::assertNothingPushed();
})->with([
    'se sorteó después de mostrarla' => [[], true],
    'se mostró sorteada y no lo está' => [['2026-12-13'], false],
]);

it('only discards the dates whose daily was drawn, never the others', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    diariaPoceada($sorteo, '2026-12-14');
    InstanciaSorteo::query()->whereKey($diaria13->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $carga = cargaDePromocion($sorteo, [
        '2026-12-12' => [ticketDePromocion(1)],
        '2026-12-13' => [ticketDePromocion(2)],
        '2026-12-14' => [ticketDePromocion(3)],
    ], ImportStatus::PorConfirmar);

    ConfirmarImportacionPoceada::execute($carga, ['2026-12-13'], true);

    expect($carga->refresh()->fechas_descartadas)->toBe(['2026-12-13'])
        ->and($carga->tickets()->orderBy('id_ticket')->pluck('id_ticket')->all())->toBe([ticketDePromocion(1), ticketDePromocion(3)]);
});

it('adds the tickets of a daily created later to that daily and to the final', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, [
        '2026-12-13' => [ticketDePromocion(1)],
        '2026-12-14' => [ticketDePromocion(2)],
    ], ImportStatus::PorConfirmar));
    sortear($diaria13);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1)])
        ->and($final->refresh()->lista_armada_en)->not->toBeNull();

    $this->post(route('sorteo.instancias.store', $sorteo), datosDeDiaria('2026-12-14'))->assertSessionHasNoErrors();
    $diaria14 = InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->whereDate('fecha_venta', '2026-12-14')->sole();

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_error)->toBeNull()
        ->and(listaDePromocion($diaria14))->toBe([ticketDePromocion(2)]);

    darPremioALaDiaria($diaria14);

    expect(fn () => sortear($final))->toThrow(new Exception('La final se sortea después de todas las diarias. Falta sortear: Diaria 2026-12-14.'))
        ->and(Ganador::where('instancia_sorteo_id', $final->id)->exists())->toBeFalse();

    sortear($diaria14);

    expect($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2)])
        ->and(sortear($final)['status'])->toBe('success')
        ->and(SorteoAudit::latest('id')->first()->snapshot_data['fechas_de_venta'])->toBe(['2026-12-13', '2026-12-14']);
});

it('outdates the final and queues the lists when a daily is created', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $final = finalPoceada($sorteo);
    $final->update(['lista_armada_en' => now(), 'lista_error' => 'No se pudo preparar la lista.', 'lista_fechas_de_venta' => ['2026-12-13']]);

    StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, ...datosDeDiaria('2026-12-14')]);

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_error)->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBeNull();
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null);
});

it('keeps the other lists when the final is created', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    $diaria->update(['lista_armada_en' => now()]);

    StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, 'nombre' => 'Final', 'fecha_ejecucion' => '2026-12-20T21:00', 'tipo' => TipoInstancia::Final->value]);

    expect($diaria->refresh()->lista_armada_en)->not->toBeNull();
});

it('takes the tickets of a daily out of the final when its sale date changes', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $diaria14 = diariaPoceada($sorteo, '2026-12-14');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, [
        '2026-12-13' => [ticketDePromocion(1)],
        '2026-12-14' => [ticketDePromocion(2)],
        '2026-12-15' => [ticketDePromocion(3)],
    ], ImportStatus::PorConfirmar));
    // Armada a mano con diarias pendientes (en uso real espera a que terminen): solo importa qué tickets filtra.
    ArmarListaPoceada::execute($final->id);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2)])
        ->and($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13', '2026-12-14']);

    UpdateInstancia::execute($diaria14, datosDeDiaria('2026-12-15'));

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBeNull()
        ->and(listaDePromocion($diaria14))->toBe([ticketDePromocion(3)]);

    sortear($diaria13);

    expect(fn () => sortear($final))->toThrow(new Exception('La final se sortea después de todas las diarias. Falta sortear: Diaria 2026-12-15.'));

    sortear($diaria14);

    expect($final->refresh()->lista_armada_en)->not->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBe(['2026-12-13', '2026-12-15'])
        ->and(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(3)])
        ->and(estaEnAlgunaLista(ticketDePromocion(2)))->toBeFalse()
        ->and(sortear($final)['status'])->toBe('success')
        ->and(SorteoAudit::latest('id')->first()->snapshot_data['fechas_de_venta'])->toBe(['2026-12-13', '2026-12-15']);
});

it('outdates the final and queues the daily when a daily changes its sale date', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    $final->update(['lista_armada_en' => now(), 'lista_error' => 'No se pudo preparar la lista.', 'lista_fechas_de_venta' => ['2026-12-13']]);

    UpdateInstancia::execute($diaria, datosDeDiaria('2026-12-12'));

    expect($diaria->refresh()->lista_armada_en)->toBeNull()
        ->and($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_error)->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBeNull();
    Queue::assertPushedTimes(PrepararListasDeSorteo::class, 1);
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === $diaria->id);
});

it('outdates and queues a daily that becomes the final', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    $diaria->update(['lista_armada_en' => now()]);

    UpdateInstancia::execute($diaria, ['nombre' => 'Final', 'fecha_ejecucion' => '2026-12-20T21:00', 'tipo' => TipoInstancia::Final->value]);

    $diaria->refresh();
    expect($diaria->tipo)->toBe(TipoInstancia::Final)
        ->and($diaria->fecha_venta)->toBeNull()
        ->and($diaria->lista_armada_en)->toBeNull()
        ->and($diaria->lista_fechas_de_venta)->toBeNull();
    Queue::assertPushedTimes(PrepararListasDeSorteo::class, 1);
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === $diaria->id);
});

it('drops the sale date of a pending daily that becomes the final from its list and its audit', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $diaria14 = diariaPoceada($sorteo, '2026-12-14');
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, [
        '2026-12-13' => [ticketDePromocion(1)],
        '2026-12-14' => [ticketDePromocion(2)],
    ], ImportStatus::PorConfirmar));

    UpdateInstancia::execute($diaria14, ['nombre' => 'Final', 'fecha_ejecucion' => now()->format('Y-m-d\TH:i'), 'tipo' => TipoInstancia::Final->value]);
    sortear($diaria13);

    expect(listaDePromocion($diaria14))->toBe([ticketDePromocion(1)])
        ->and($diaria14->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13'])
        ->and(sortear($diaria14)['carton_number'])->toBe(ticketDePromocion(1))
        ->and(SorteoAudit::latest('id')->first()->snapshot_data['fechas_de_venta'])->toBe(['2026-12-13'])
        ->and(SorteoAudit::latest('id')->first()->participants_pool_size)->toBe(1)
        ->and(estaEnAlgunaLista(ticketDePromocion(2)))->toBeFalse();
});

it('locks the pending instances before the sorteo when a daily is created or edited', function (string $accion) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    finalPoceada($sorteo);

    DB::enableQueryLog();
    $accion === 'crear'
        ? StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, ...datosDeDiaria('2026-12-14')])
        : UpdateInstancia::execute($diaria, datosDeDiaria('2026-12-14'));
    $consultas = collect(DB::getQueryLog())->pluck('query')->values();
    DB::disableQueryLog();

    $instancias = $consultas->search(fn (string $consulta): bool => str_contains($consulta, 'from "instancias_sorteo"') && str_contains($consulta, '"estado" = ?'));
    $sorteoLock = $consultas->search(fn (string $consulta, int $indice): bool => $indice > $instancias && str_contains($consulta, 'from "sorteos"'));
    $primeraEscritura = $consultas->search(fn (string $consulta): bool => str_starts_with($consulta, 'insert ') || str_starts_with($consulta, 'update '));

    expect($instancias)->toBeInt()
        ->and($sorteoLock)->toBeGreaterThan($instancias)
        ->and($primeraEscritura)->toBeGreaterThan($sorteoLock);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$instancias])->toEndWith('for update')
            ->and($consultas[$sorteoLock])->toEndWith('for update');
    }
})->with(['crear', 'editar']);

it('does not lock the pending instances when the promotion dates cannot change', function (string $accion) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    DB::enableQueryLog();
    $accion === 'final'
        ? StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, 'nombre' => 'Final', 'fecha_ejecucion' => '2026-12-20T21:00', 'tipo' => TipoInstancia::Final->value])
        : UpdateInstancia::execute($diaria, [...datosDeDiaria('2026-12-13'), 'nombre' => 'Otro nombre']);
    $consultas = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($consultas->contains(fn (string $consulta): bool => str_contains($consulta, 'from "instancias_sorteo"') && str_contains($consulta, '"estado" = ?')))->toBeFalse()
        ->and(InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->count())->toBe($accion === 'final' ? 2 : 1);
})->with(['final', 'solo el nombre']);

it('locks a finished instance in id order with the pending ones before refusing to edit it', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $terminada = diariaPoceada($sorteo, '2026-12-13');
    diariaPoceada($sorteo, '2026-12-14');
    finalPoceada($sorteo);
    $terminada->update(['estado' => InstanciaStatus::Finalizada]);

    DB::enableQueryLog();
    $intento = fn () => UpdateInstancia::execute($terminada, datosDeDiaria('2026-12-15'));

    expect($intento)->toThrow(ValidationException::class, 'La instancia ya finalizó: no se puede modificar.');

    $bloqueo = collect(DB::getQueryLog())->first(fn (array $consulta): bool => str_contains($consulta['query'], 'from "instancias_sorteo"') && str_contains($consulta['query'], '"estado" = ?'));
    DB::disableQueryLog();

    expect($bloqueo['query'])->toContain('or "id" = ?')
        ->and($bloqueo['query'])->toContain('order by "id" asc')
        ->and($bloqueo['bindings'])->toContain($terminada->id)
        ->and($terminada->refresh()->fecha_venta->toDateString())->toBe('2026-12-13');

    if (DB::getDriverName() === 'pgsql') {
        expect($bloqueo['query'])->toEndWith('for update');
    }
});

it('asks to try again when the instance changed between the first read and the locks', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    $primeraLectura = true;
    InstanciaSorteo::retrieved(function (InstanciaSorteo $leida) use (&$primeraLectura, $diaria): void {
        if ($primeraLectura && $leida->id === $diaria->id) {
            $primeraLectura = false;
            DB::table('instancias_sorteo')->where('id', $diaria->id)->update(['fecha_venta' => '2026-12-12']);
        }
    });

    expect(fn () => UpdateInstancia::execute($diaria, datosDeDiaria('2026-12-13')))
        ->toThrow(ValidationException::class, UpdateInstancia::INSTANCIA_CAMBIADA);
    Queue::assertNothingPushed();
});

it('refuses to add or move a daily once the final has winners', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo, [2]);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1), ticketDePromocion(2)]], ImportStatus::PorConfirmar));
    sortear($diaria13);
    sortear($final);
    $agregada = InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => 'Agregada antes de la regla',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
        'tipo' => TipoInstancia::Diaria,
        'fecha_venta' => '2026-12-15',
    ]);
    $listaDeLaFinal = $final->refresh()->lista_armada_en;

    $this->post(route('sorteo.instancias.store', $sorteo), datosDeDiaria('2026-12-14'))
        ->assertSessionHasErrors(['error' => VerificarTipoYFechaDeVenta::DIARIAS_CERRADAS]);

    expect(fn () => UpdateInstancia::execute($agregada, datosDeDiaria('2026-12-16')))
        ->toThrow(ValidationException::class, VerificarTipoYFechaDeVenta::DIARIAS_CERRADAS)
        ->and(InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->count())->toBe(3)
        ->and($agregada->refresh()->fecha_venta->toDateString())->toBe('2026-12-15')
        ->and($final->refresh()->lista_armada_en?->toDateTimeString())->toBe($listaDeLaFinal->toDateTimeString());
});

it('still refuses a new daily once the final is finished', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]], ImportStatus::PorConfirmar));
    sortear($diaria13);
    sortear($final);

    expect($final->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    $this->post(route('sorteo.instancias.store', $sorteo), datosDeDiaria('2026-12-14'))
        ->assertSessionHasErrors(['error' => VerificarTipoYFechaDeVenta::DIARIAS_CERRADAS]);

    expect(InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->count())->toBe(2);
});

it('sends a late ticket of a daily that already has winners only to the final', function () {
    fijarIndiceSorteado(0);
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13', [2]);
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1), ticketDePromocion(2)]], ImportStatus::PorConfirmar));
    sortear($diaria13);
    $tardio = cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(3)]], ImportStatus::PorConfirmar);

    expect($diaria13->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(avisosDeCarga($sorteo, $tardio))->toBe(['2026-12-13' => 'diaria_sorteada']);

    ConfirmarImportacionPoceada::execute($tardio, ['2026-12-13']);

    expect(listaDePromocion($diaria13))->toBe([ticketDePromocion(2)]);

    sortear($diaria13);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2), ticketDePromocion(3)]);
});

it('audits the sale dates the final list was built with', function () {
    $sorteo = sorteoPoceada();
    $diaria15 = diariaPoceada($sorteo, '2026-12-15');
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, [
        '2026-12-12' => [ticketDePromocion(1)],
        '2026-12-13' => [ticketDePromocion(2)],
        '2026-12-15' => [ticketDePromocion(3)],
    ], ImportStatus::PorConfirmar));

    sortear($diaria13);
    $auditoriaDiaria = SorteoAudit::latest('id')->first()->snapshot_data;
    sortear($diaria15);
    sortear($final);
    $auditoriaFinal = SorteoAudit::latest('id')->first()->snapshot_data;

    expect($auditoriaFinal)->toMatchArray([
        'modalidad' => 'poceada',
        'tipo_instancia' => 'final',
        'fecha_venta' => null,
        'fechas_de_venta' => ['2026-12-13', '2026-12-15'],
    ])
        ->and(SorteoAudit::latest('id')->first()->participants_pool_size)->toBe(2)
        ->and($auditoriaDiaria)->toMatchArray(['tipo_instancia' => 'diaria', 'fecha_venta' => '2026-12-13'])
        ->and($auditoriaDiaria)->not->toHaveKey('fechas_de_venta');
});

it('audits the sale dates stored when the final list was built', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]], ImportStatus::PorConfirmar));
    sortear($diaria13);

    expect($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13'])
        ->and($diaria13->refresh()->lista_fechas_de_venta)->toBeNull();

    // Una diaria que aparece sin pasar por las acciones no cambia lo que se armó ni lo que se audita.
    InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => 'Agregada por fuera',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Finalizada,
        'tipo' => TipoInstancia::Diaria,
        'fecha_venta' => '2026-12-14',
    ]);
    sortear($final);

    expect(SorteoAudit::latest('id')->first()->snapshot_data['fechas_de_venta'])->toBe(['2026-12-13']);
});

it('clears the stored sale dates whenever the final list is outdated', function (Closure $desactualizar) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    InstanciaSorteo::query()->whereKey($diaria13->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);
    $carga = cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]]);
    ArmarListaPoceada::execute($final->id);

    expect($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13']);

    $desactualizar($sorteo, $carga);

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBeNull();
})->with([
    'crear una diaria' => fn (Sorteo $sorteo) => StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, ...datosDeDiaria('2026-12-14')]),
    'confirmar un archivo' => fn (Sorteo $sorteo) => ConfirmarImportacionPoceada::execute(cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(2)]], ImportStatus::PorConfirmar), ['2026-12-13']),
    'descartar un archivo confirmado' => fn (Sorteo $sorteo, ImportLog $carga) => DescartarImportacionPoceada::execute($carga),
]);

it('rebuilds a final whose list was built without storing its sale dates', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    InstanciaSorteo::query()->whereKey($diaria13->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);
    cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)]]);
    ArmarListaPoceada::execute($final->id);
    $final->update(['lista_fechas_de_venta' => null]);

    expect(fn () => sortear($final))->toThrow(new Exception(ReglasDeModalidad::LISTA_POCEADA_DESACTUALIZADA))
        ->and(collect(DetalleSorteo::execute($sorteo)['instancias'])->firstWhere('id', $final->id))
        ->toMatchArray(['paso' => 'sin_lista', 'lista_al_dia' => false])
        ->and(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13'])
        ->and(sortear($final)['status'])->toBe('success');
});

it('adds to the final the tickets of its own extra sale date, and only to the final', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    $final->update(['fecha_venta' => '2026-12-16']);
    $carga = cargaDePromocion($sorteo, [
        '2026-12-13' => [ticketDePromocion(1)],
        '2026-12-15' => [ticketDePromocion(2)],
        '2026-12-16' => [ticketDePromocion(3)],
    ]);

    ArmarListaPoceada::execute($diaria13->id);
    sortear($diaria13);
    ArmarListaPoceada::execute($final->id);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(3)])
        ->and($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13', '2026-12-16'])
        ->and(avisosDeCarga($sorteo, $carga))->toBe(['2026-12-13' => 'diaria_sorteada', '2026-12-15' => 'fuera_de_promocion', '2026-12-16' => 'final']);

    sortear($final);

    expect(SorteoAudit::latest('id')->first()->snapshot_data)->toMatchArray([
        'tipo_instancia' => 'final',
        'fecha_venta' => '2026-12-16',
        'fechas_de_venta' => ['2026-12-13', '2026-12-16'],
    ]);
});

it('outdates the final when its extra sale date changes', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-13');
    $final = finalPoceada($sorteo);
    cargaDePromocion($sorteo, ['2026-12-13' => [ticketDePromocion(1)], '2026-12-16' => [ticketDePromocion(2)]]);
    ArmarListaPoceada::execute($final->id);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1)]);

    UpdateInstancia::execute($final, ['nombre' => 'Sorteo final', 'fecha_ejecucion' => '2026-12-16T21:00', 'tipo' => 'final', 'fecha_venta' => '2026-12-16']);

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->fecha_venta->toDateString())->toBe('2026-12-16');

    ArmarListaPoceada::execute($final->id);

    expect(listaDePromocion($final))->toBe([ticketDePromocion(1), ticketDePromocion(2)]);
});
