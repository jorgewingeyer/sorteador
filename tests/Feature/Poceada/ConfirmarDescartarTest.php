<?php

use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Poceada\ResumenImportacionPoceada;
use App\Actions\Sorteo\ResetearGanadores;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Contracts\Queue\Queue as ConexionDeCola;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Carga con tickets y un resumen coherente con ellos.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function cargaPoceadaConResumen(Sorteo $sorteo, array $ticketsPorFecha, ImportStatus $estado): ImportLog
{
    $carga = cargaPoceada($sorteo, $ticketsPorFecha, $estado);
    $carga->update(['resumen' => ['por_fecha' => array_map('count', $ticketsPorFecha)], 'sha256' => hash('sha256', 'archivo')]);

    return $carga->refresh();
}

function darGanadorPoceada(InstanciaSorteo $instancia, ImportLog $carga): void
{
    $ticket = $carga->tickets()->firstOrFail();

    Ganador::create([
        'instancia_sorteo_id' => $instancia->id,
        'carton_number' => (int) $ticket->id_ticket,
        'premio_instancia_id' => $instancia->premiosInstancia()->firstOrFail()->id,
        'winning_position' => 1,
        'ticket_poceada_id' => $ticket->id,
    ]);
}

/**
 * @return array<string, array<int, string>>|null
 */
function erroresDe(Closure $accion): ?array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return null;
}

it('confirms an import and marks the affected lists as outdated', function () {
    Queue::fake();
    $usuario = User::factory()->create();
    $this->actingAs($usuario);

    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    $armada = now()->subHour();
    InstanciaSorteo::query()->update(['lista_armada_en' => $armada]);

    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1', '2']], ImportStatus::PorConfirmar);

    ConfirmarImportacionPoceada::execute($carga);

    $carga->refresh();
    expect($carga->status)->toBe(ImportStatus::Completada)
        ->and($carga->confirmada_en)->not->toBeNull()
        ->and($carga->confirmada_por)->toBe($usuario->id)
        ->and($diaria21->refresh()->lista_armada_en)->toBeNull()
        ->and($final->refresh()->lista_armada_en)->toBeNull()
        ->and($diaria22->refresh()->lista_armada_en)->not->toBeNull();

    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id);
});

it('clears the error of a failed list that a confirmation outdates', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    InstanciaSorteo::query()->update(['lista_error' => 'No se pudo preparar la lista.']);
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    ConfirmarImportacionPoceada::execute($carga);

    expect($diaria21->refresh()->lista_error)->toBeNull()
        ->and($diaria22->refresh()->lista_error)->toBe('No se pudo preparar la lista.');
});

it('leaves finished or already drawn instances untouched when confirming', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $conGanador = diariaPoceada($sorteo, '2026-12-21');
    $finalizada = diariaPoceada($sorteo, '2026-12-23');
    $finalizada->update(['estado' => InstanciaStatus::Finalizada]);
    $armada = now()->subHour();
    InstanciaSorteo::query()->update(['lista_armada_en' => $armada]);

    $previa = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['9']], ImportStatus::Completada);
    darGanadorPoceada($conGanador, $previa);

    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1'], '2026-12-23' => ['2']], ImportStatus::PorConfirmar);
    ConfirmarImportacionPoceada::execute($carga, ['2026-12-21', '2026-12-23']);

    expect($conGanador->refresh()->lista_armada_en)->not->toBeNull()
        ->and($finalizada->refresh()->lista_armada_en)->not->toBeNull();
});

it('refuses to confirm twice', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    ConfirmarImportacionPoceada::execute($carga);

    expect(erroresDe(fn () => ConfirmarImportacionPoceada::execute($carga)))
        ->toBe(['error' => ['Solo se puede confirmar un archivo procesado que espera confirmación.']]);
    Queue::assertPushed(PrepararListasDeSorteo::class, 1);
});

it('refuses to confirm an import that is still processing', function () {
    $carga = cargaPoceadaConResumen(sorteoPoceada(), ['2026-12-21' => ['1']], ImportStatus::Procesando);

    expect(ConfirmarImportacionPoceada::motivoParaNoConfirmar($carga))
        ->toBe('Solo se puede confirmar un archivo procesado que espera confirmación.');
});

it('refuses to add tickets once the final has winners', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $final = finalPoceada($sorteo);
    $previa = cargaPoceadaConResumen($sorteo, ['2026-12-20' => ['9']], ImportStatus::Completada);
    darGanadorPoceada($final, $previa);

    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    expect(erroresDe(fn () => ConfirmarImportacionPoceada::execute($carga)))
        ->toBe(['error' => ['La final ya tiene ganadores: no se pueden sumar tickets.']])
        ->and($carga->refresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and($carga->confirmada_en)->toBeNull();
    Queue::assertNothingPushed();
});

it('discards an import deleting its tickets but keeping its record', function () {
    Queue::fake();
    $usuario = User::factory()->create();
    $this->actingAs($usuario);
    $sorteo = sorteoPoceada();
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1', '2']], ImportStatus::PorConfirmar);

    DescartarImportacionPoceada::execute($carga);

    $carga->refresh();
    expect(TicketPoceada::count())->toBe(0)
        ->and($carga->status)->toBe(ImportStatus::Descartada)
        ->and($carga->descartada_en)->not->toBeNull()
        ->and($carga->descartada_por)->toBe($usuario->id)
        ->and($carga->sha256)->toBe(hash('sha256', 'archivo'));
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null);
});

it('discards a confirmed import, marks lists as outdated and rebuilds them', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);
    InstanciaSorteo::query()->update(['lista_armada_en' => now()->subHour()]);
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);

    DescartarImportacionPoceada::execute($carga);

    expect($carga->refresh()->status)->toBe(ImportStatus::Descartada)
        ->and($diaria->refresh()->lista_armada_en)->toBeNull()
        ->and($final->refresh()->lista_armada_en)->toBeNull()
        ->and(TicketPoceada::count())->toBe(0);
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id);
});

it('discards a processing import', function () {
    $carga = cargaPoceadaConResumen(sorteoPoceada(), ['2026-12-21' => ['1']], ImportStatus::Procesando);

    DescartarImportacionPoceada::execute($carga);

    expect($carga->refresh()->status)->toBe(ImportStatus::Descartada);
});

it('refuses to discard an import that took part in a draw', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-22');
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-22' => ['1'], '2026-12-21' => ['2']], ImportStatus::Completada);
    ArmarListaPoceada::execute($diaria->id);
    sortear($diaria);

    expect(erroresDe(fn () => DescartarImportacionPoceada::execute($carga)))
        ->toBe(['error' => ['No se puede descartar: el archivo intervino en un sorteo ya realizado (Sorteo diario 2026-12-22) y su auditoría lo cita.']])
        ->and($carga->refresh()->status)->toBe(ImportStatus::Completada)
        ->and(TicketPoceada::count())->toBe(2);
});

it('discards an import with early sales of a daily drawn before it was confirmed', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $primera = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);
    ArmarListaPoceada::execute($diaria21->id);
    sortear($diaria21);

    // El archivo del 22 trae ventas anticipadas del 21: no entró en la lista de esa diaria ni en su auditoría.
    $segunda = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['2'], '2026-12-22' => ['3']], ImportStatus::Completada);

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($segunda))->toBeNull()
        ->and(DescartarImportacionPoceada::motivoParaNoDescartar($primera))->toContain('Sorteo diario 2026-12-21');

    DescartarImportacionPoceada::execute($segunda);

    expect($segunda->refresh()->status)->toBe(ImportStatus::Descartada)
        ->and(TicketPoceada::pluck('id_ticket')->all())->toBe(['1'])
        ->and($diaria22->refresh()->lista_armada_en)->toBeNull();
});

it('lets discard an import cited only by audits annulled by a reset', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);
    ArmarListaPoceada::execute($diaria->id);
    sortear($diaria);
    ResetearGanadores::execute($sorteo->id, 'Sorteo de prueba');

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($carga))->toBeNull();
});

it('refuses to discard an import holding the ticket of a winner', function () {
    $sorteo = sorteoPoceada();
    $final = finalPoceada($sorteo);
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);
    darGanadorPoceada($final, $carga);

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($carga))->toBe(DescartarImportacionPoceada::CON_GANADORES)
        ->and(erroresDe(fn () => DescartarImportacionPoceada::execute($carga)))->toBe(['error' => [DescartarImportacionPoceada::CON_GANADORES]])
        ->and(TicketPoceada::count())->toBe(1);
});

it('refuses to discard an import whose tickets a later import skipped as repeated', function () {
    $sorteo = sorteoPoceada();
    $primera = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1', '2']], ImportStatus::Completada);
    $segunda = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['3']], ImportStatus::Completada);
    $segunda->update(['file_name' => 'AQP-corregido.txt', 'resumen' => [...$segunda->resumen, 'ya_cargados_en' => [$primera->id => 2]]]);

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($primera))
        ->toBe('No se puede descartar: el archivo "AQP-corregido.txt" trae 2 tickets de este que se omitieron como repetidos. Descarta primero ese archivo.')
        ->and(DescartarImportacionPoceada::motivoParaNoDescartar($segunda))->toBeNull();

    $segunda->update(['status' => ImportStatus::Descartada]);

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($primera))->toBeNull();
});

it('refuses to discard a confirmed import while another one is processing or waiting', function (ImportStatus $estado) {
    $sorteo = sorteoPoceada();
    $confirmada = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);
    $otra = cargaPoceadaConResumen($sorteo, ['2026-12-22' => ['2']], $estado);

    expect(DescartarImportacionPoceada::motivoParaNoDescartar($confirmada))->toBe(DescartarImportacionPoceada::OTRA_SIN_TERMINAR)
        ->and(DescartarImportacionPoceada::motivoParaNoDescartar($otra))->toBeNull();
})->with([
    'en proceso' => [ImportStatus::Procesando],
    'por confirmar' => [ImportStatus::PorConfirmar],
]);

it('refuses to discard twice', function () {
    $carga = cargaPoceadaConResumen(sorteoPoceada(), ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    DescartarImportacionPoceada::execute($carga);

    expect(erroresDe(fn () => DescartarImportacionPoceada::execute($carga)))
        ->toBe(['error' => ['Este archivo ya fue descartado.']]);
});

it('lets the same file be uploaded again after discarding it', function () {
    Storage::fake('local');
    Queue::fake();
    $sorteo = sorteoPoceada();
    $contenido = [lineaPoceada(['id_ticket' => '000000000000000001'])];

    $primera = ImportarArchivoPoceada::execute(archivoPoceada($contenido), $sorteo);
    DescartarImportacionPoceada::execute($primera);

    $segunda = ImportarArchivoPoceada::execute(archivoPoceada($contenido), $sorteo);

    expect($segunda->id)->not->toBe($primera->id)
        ->and($segunda->sha256)->toBe($primera->sha256)
        ->and($segunda->status)->toBe(ImportStatus::Procesando);
});

it('describes each sale date with its daily instance', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');
    $sorteada = diariaPoceada($sorteo, '2026-12-22');
    diariaPoceada($sorteo, '2026-12-24');
    finalPoceada($sorteo)->update(['fecha_venta' => '2026-12-26']);
    $carga = cargaPoceadaConResumen($sorteo, [
        '2026-12-26' => ['6'],
        '2026-12-25' => ['5'],
        '2026-12-23' => ['4'],
        '2026-12-20' => ['3'],
        '2026-12-21' => ['1'],
        '2026-12-22' => ['2'],
    ], ImportStatus::PorConfirmar);
    darGanadorPoceada($sorteada, $carga);

    $fechas = ResumenImportacionPoceada::execute($sorteo)[0]['fechas'];

    expect(collect($fechas)->pluck('aviso', 'fecha')->all())
        ->toBe([
            '2026-12-20' => 'fuera_de_promocion',
            '2026-12-21' => 'diaria_pendiente',
            '2026-12-22' => 'diaria_sorteada',
            '2026-12-23' => 'sin_diaria',
            '2026-12-25' => 'fuera_de_promocion',
            '2026-12-26' => 'final',
        ])
        ->and(collect($fechas)->pluck('instancia', 'fecha')->only(['2026-12-21', '2026-12-22', '2026-12-23'])->all())
        ->toBe(['2026-12-21' => 'Sorteo diario 2026-12-21', '2026-12-22' => 'Sorteo diario 2026-12-22', '2026-12-23' => null])
        ->and($fechas[1]['tickets'])->toBe(1);
});

it('marks every sale date as out of the promotion while the sorteo has no dailies', function () {
    $sorteo = sorteoPoceada();
    cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    expect(ResumenImportacionPoceada::execute($sorteo)[0]['fechas'][0]['aviso'])->toBe('fuera_de_promocion');
});

it('lists imports newest first with their permissions and without per-date queries', function () {
    $sorteo = sorteoPoceada();
    $usuario = User::factory()->create(['name' => 'Operadora']);
    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $fecha) {
        diariaPoceada($sorteo, $fecha);
    }
    $vieja = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Descartada);
    $nueva = cargaPoceadaConResumen($sorteo, ['2026-12-22' => ['2'], '2026-12-23' => ['3'], '2026-12-24' => ['4']], ImportStatus::PorConfirmar);
    $nueva->update(['user_id' => $usuario->id, 'imported_rows' => 3, 'skipped_rows' => 1, 'error_log' => [['type' => 'x']]]);

    DB::enableQueryLog();
    $resumen = ResumenImportacionPoceada::execute($sorteo);
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($resumen)->toHaveCount(2)
        ->and($resumen[0]['id'])->toBe($nueva->id)
        ->and($resumen[0]['usuario'])->toBe('Operadora')
        ->and($resumen[0]['procesadas'])->toBe(4)
        ->and($resumen[0]['errores'])->toBe([['type' => 'x']])
        ->and($resumen[0]['status'])->toBe('por_confirmar')
        ->and($resumen[0]['puede_confirmar'])->toBeTrue()
        ->and($resumen[0]['motivo_no_confirmar'])->toBeNull()
        ->and($resumen[0]['puede_descartar'])->toBeTrue()
        ->and($resumen[1]['id'])->toBe($vieja->id)
        ->and($resumen[1]['usuario'])->toBeNull()
        ->and($resumen[1]['puede_confirmar'])->toBeFalse()
        ->and($resumen[1]['motivo_no_confirmar'])->toBe('Solo se puede confirmar un archivo procesado que espera confirmación.')
        ->and($resumen[1]['puede_descartar'])->toBeFalse()
        ->and($resumen[1]['motivo_no_descartar'])->toBe('Este archivo ya fue descartado.')
        ->and($consultas)->toBeLessThanOrEqual(9);
});

it('locks the pending instances, then the sorteo, then the import when confirming or discarding', function (string $accion, ImportStatus $estado) {
    Queue::fake();
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');
    finalPoceada($sorteo);
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], $estado);

    DB::enableQueryLog();
    $accion === 'confirmar' ? ConfirmarImportacionPoceada::execute($carga) : DescartarImportacionPoceada::execute($carga);
    $consultas = collect(DB::getQueryLog())->pluck('query')->values();
    DB::disableQueryLog();

    $instancias = $consultas->search(fn (string $consulta): bool => str_contains($consulta, 'from "instancias_sorteo"'));
    $sorteoLock = $consultas->search(fn (string $consulta, int $indice): bool => $indice > $instancias && str_contains($consulta, 'from "sorteos"'));
    $cargaLock = $consultas->search(fn (string $consulta, int $indice): bool => $indice > $sorteoLock && str_contains($consulta, 'from "import_logs"'));
    $primeraEscritura = $consultas->search(fn (string $consulta): bool => str_starts_with($consulta, 'update ') || str_starts_with($consulta, 'delete '));

    expect($instancias)->toBeInt()
        ->and($sorteoLock)->toBeGreaterThan($instancias)
        ->and($cargaLock)->toBeGreaterThan($sorteoLock)
        ->and($primeraEscritura)->toBeGreaterThan($cargaLock);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$instancias])->toEndWith('for update')
            ->and($consultas[$sorteoLock])->toEndWith('for update')
            ->and($consultas[$cargaLock])->toEndWith('for update');
    }
})->with([
    'confirmar' => ['confirmar', ImportStatus::PorConfirmar],
    'descartar' => ['descartar', ImportStatus::Completada],
]);

it('evaluates the breakdown with a fixed number of queries however many imports there are', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    finalPoceada($sorteo);
    $primera = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], ImportStatus::Completada);
    darGanadorPoceada($diaria, $primera);

    $contar = function () use ($sorteo): int {
        DB::enableQueryLog();
        ResumenImportacionPoceada::execute($sorteo);
        $total = count(DB::getQueryLog());
        DB::flushQueryLog();
        DB::disableQueryLog();

        return $total;
    };

    $conUna = $contar();

    cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['2']], ImportStatus::Completada);
    cargaPoceadaConResumen($sorteo, ['2026-12-22' => ['3']], ImportStatus::Completada);
    cargaPoceadaConResumen($sorteo, ['2026-12-22' => ['4']], ImportStatus::PorConfirmar);

    $resumen = ResumenImportacionPoceada::execute($sorteo);

    expect($contar())->toBe($conUna)
        ->and($resumen[3]['puede_descartar'])->toBeFalse()
        ->and($resumen[3]['motivo_no_descartar'])->toBe(DescartarImportacionPoceada::CON_GANADORES)
        ->and($resumen[2]['motivo_no_descartar'])->toBe(DescartarImportacionPoceada::OTRA_SIN_TERMINAR)
        ->and($resumen[1]['puede_descartar'])->toBeFalse()
        ->and($resumen[0]['puede_confirmar'])->toBeTrue()
        ->and($resumen[0]['puede_descartar'])->toBeTrue();
});

it('keeps a committed confirmation or discard when the list job cannot be queued', function (string $accion, ImportStatus $estado, ImportStatus $esperado) {
    Exceptions::fake();
    $sorteo = sorteoPoceada();
    $carga = cargaPoceadaConResumen($sorteo, ['2026-12-21' => ['1']], $estado);
    $falla = new RuntimeException('La cola no responde.');
    $conexion = Mockery::mock(ConexionDeCola::class);
    $conexion->shouldReceive('push')->andThrow($falla);
    Queue::shouldReceive('connection')->andReturn($conexion);

    $accion === 'confirmar' ? ConfirmarImportacionPoceada::execute($carga) : DescartarImportacionPoceada::execute($carga);

    expect($carga->refresh()->status)->toBe($esperado);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e === $falla);
})->with([
    'confirmar' => ['confirmar', ImportStatus::PorConfirmar, ImportStatus::Completada],
    'descartar uno por confirmar' => ['descartar', ImportStatus::PorConfirmar, ImportStatus::Descartada],
    'descartar uno confirmado' => ['descartar', ImportStatus::Completada, ImportStatus::Descartada],
]);
