<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Verificacion\VerificarAuditoria;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\TicketPoceada;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Número de ticket de 18 cifras.
 */
function ticketVerificado(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Línea con el ticket y la fecha de venta (Y-m-d) dados.
 *
 * @param  array<string, string>  $campos
 */
function lineaVerificada(int $numero, string $fecha, array $campos = []): string
{
    return lineaPoceada(['id_ticket' => ticketVerificado($numero), 'fecha' => date('dmY', strtotime($fecha)), ...$campos]);
}

/**
 * Sube el archivo, lo procesa la cola (sync) y lo confirma: la cola arma las listas.
 *
 * @param  array<int, string>  $lineas
 */
function subirYConfirmar(Sorteo $sorteo, array $lineas, string $nombre = 'AQP.txt'): ImportLog
{
    $carga = ImportarArchivoPoceada::execute(archivoPoceada($lineas, $nombre), $sorteo);
    ConfirmarImportacionPoceada::execute($carga->refresh());

    return $carga->refresh();
}

/**
 * Promoción con dos diarias y una final de dos premios, sorteadas por completo con el flujo real.
 *
 * @return object{sorteo: Sorteo, diaria: InstanciaSorteo, otraDiaria: InstanciaSorteo, final: InstanciaSorteo, primera: ImportLog, segunda: ImportLog}
 */
function promocionSorteada(): object
{
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $otraDiaria = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo, [2]);

    $primera = subirYConfirmar($sorteo, [
        lineaVerificada(5, '2026-12-21'),
        lineaVerificada(3, '2026-12-21'),
        lineaVerificada(9, '2026-12-21', ['estado' => 'A']),
        lineaVerificada(1, '2026-12-21', ['estado' => 'R']),
        lineaVerificada(3, '2026-12-22'),
        substr(lineaPoceada(), 0, 40),
        lineaVerificada(7, '2026-12-20'),
    ], 'AQP_21.txt');

    $segunda = subirYConfirmar($sorteo, [
        lineaVerificada(4, '2026-12-22'),
        lineaVerificada(2, '2026-12-22'),
        lineaVerificada(5, '2026-12-22'),
        lineaVerificada(6, '2026-12-21'),
        '',
    ], 'AQP_22.txt');

    fijarIndiceSorteado(1);
    sortear($diaria->refresh());
    sortear($otraDiaria->refresh());

    fijarIndiceSorteado(2);
    sortear($final->refresh());
    fijarIndiceSorteado(0);
    sortear($final->refresh());

    return (object) compact('sorteo', 'diaria', 'otraDiaria', 'final', 'primera', 'segunda');
}

/**
 * Descarta la carga como se podía antes de que el descarte exigiera que ninguna carga posterior hubiera
 * omitido tickets suyos por repetidos: borra sus tickets y la marca descartada ahora.
 */
function descartarComoAntes(ImportLog $carga): void
{
    $carga->tickets()->delete();
    $carga->update(['status' => ImportStatus::Descartada, 'descartada_en' => now()]);
}

/**
 * @return list<array<string, mixed>>
 */
function verificarSorteo(Sorteo $sorteo): array
{
    return VerificarAuditoria::varias(SorteoAudit::query()->whereHas('instanciaSorteo', fn ($query) => $query->where('sorteo_id', $sorteo->id))->orderBy('id')->get());
}

/**
 * @param  array<string, mixed>  $verificacion
 */
function resultadoDe(array $verificacion, string $comprobacion): ?string
{
    return collect($verificacion['comprobaciones'])->firstWhere('comprobacion', $comprobacion)['resultado'] ?? null;
}

it('verifies the dailies and the final of a Poceada promotion', function () {
    $caso = promocionSorteada();

    $verificaciones = verificarSorteo($caso->sorteo);

    expect($verificaciones)->toHaveCount(4)
        ->and(array_column($verificaciones, 'resultado'))->each->toBe(VerificarAuditoria::OK)
        ->and(array_column($verificaciones, 'ganador'))->toBe([ticketVerificado(3), ticketVerificado(4), ticketVerificado(3), ticketVerificado(1)])
        ->and(array_column($verificaciones[0]['comprobaciones'], 'comprobacion'))->toBe(['Archivos de las cargas', 'Lista desde los archivos', 'Lista desde tickets_poceada', 'Ganador registrado'])
        ->and(SorteoAudit::query()->orderBy('id')->pluck('participants_pool_size')->all())->toBe([4, 2, 6, 5]);

    $this->artisan('sorteo:verificar', ['--sorteo' => $caso->sorteo->id])
        ->expectsOutputToContain('4 auditoría(s): 4 OK, 0 DIFERENTE, 0 NO VERIFICABLE.')
        ->assertExitCode(0);
});

it('verifies a single audit and the audits of an instance', function () {
    $caso = promocionSorteada();
    $auditoria = SorteoAudit::query()->where('instancia_sorteo_id', $caso->final->id)->orderBy('id')->first();

    $this->artisan('sorteo:verificar', ['auditoria' => $auditoria->id])
        ->expectsOutputToContain('1 auditoría(s): 1 OK')
        ->assertExitCode(0);

    $this->artisan('sorteo:verificar', ['--instancia' => $caso->final->id])
        ->expectsOutputToContain('2 auditoría(s): 2 OK')
        ->assertExitCode(0);
});

it('reports a ticket altered in the database as different', function () {
    $caso = promocionSorteada();
    TicketPoceada::query()->where('id_ticket', ticketVerificado(6))->update(['fecha_venta' => '2026-12-22']);

    $diaria = VerificarAuditoria::execute(SorteoAudit::query()->where('instancia_sorteo_id', $caso->diaria->id)->sole());

    expect($diaria['resultado'])->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($diaria, 'Lista desde tickets_poceada'))->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($diaria, 'Lista desde los archivos'))->toBe(VerificarAuditoria::OK)
        ->and($diaria['motivo'])->toContain('N es 4 en la auditoría y 3 en la lista recalculada');

    $this->artisan('sorteo:verificar', ['--sorteo' => $caso->sorteo->id])
        ->expectsOutputToContain('DIFERENTE')
        ->assertExitCode(1);
});

it('reports an altered file as different', function () {
    $caso = promocionSorteada();
    $disco = Storage::disk('local');
    $disco->put($caso->segunda->archivo, str_replace(ticketVerificado(6), ticketVerificado(8), $disco->get($caso->segunda->archivo)));

    $verificaciones = verificarSorteo($caso->sorteo);

    expect(array_column($verificaciones, 'resultado'))->each->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($verificaciones[0], 'Archivos de las cargas'))->toBe(VerificarAuditoria::DIFERENTE)
        ->and($verificaciones[0]['motivo'])->toContain("El archivo de la carga {$caso->segunda->id} no coincide con su SHA-256");

    $this->artisan('sorteo:verificar', ['--sorteo' => $caso->sorteo->id])->assertExitCode(1);
});

it('reports a different winner when the winning ticket is changed in the database', function () {
    $caso = promocionSorteada();
    $auditoria = SorteoAudit::query()->where('instancia_sorteo_id', $caso->otraDiaria->id)->sole();
    $auditoria->update(['winning_carton_number' => ticketVerificado(2)]);

    $verificacion = VerificarAuditoria::execute($auditoria->refresh());

    expect($verificacion['resultado'])->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($verificacion, 'Lista desde los archivos'))->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($verificacion, 'Ganador registrado'))->toBe(VerificarAuditoria::DIFERENTE)
        ->and($verificacion['motivo'])->toContain('índice 1 está '.ticketVerificado(4).', no el ganador '.ticketVerificado(2));
});

it('cannot verify from the files when a file is missing', function () {
    $caso = promocionSorteada();
    Storage::disk('local')->delete($caso->primera->archivo);

    $verificacion = verificarSorteo($caso->sorteo)[0];

    expect($verificacion['resultado'])->toBe(VerificarAuditoria::NO_VERIFICABLE)
        ->and(resultadoDe($verificacion, 'Archivos de las cargas'))->toBe(VerificarAuditoria::NO_VERIFICABLE)
        ->and(resultadoDe($verificacion, 'Lista desde los archivos'))->toBe(VerificarAuditoria::NO_VERIFICABLE)
        ->and(resultadoDe($verificacion, 'Lista desde tickets_poceada'))->toBe(VerificarAuditoria::OK)
        ->and($verificacion['motivo'])->toContain("No está el archivo de la carga {$caso->primera->id}");

    $this->artisan('sorteo:verificar', ['--sorteo' => $caso->sorteo->id])
        ->expectsOutputToContain('NO VERIFICABLE')
        ->assertExitCode(0);
});

it('applies the repeated ticket rule of a load discarded after the next one was uploaded', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $primera = subirYConfirmar($sorteo, [lineaVerificada(7, '2026-12-21')]);
    $this->travel(1)->minutes();
    subirYConfirmar($sorteo, [lineaVerificada(7, '2026-12-21'), lineaVerificada(8, '2026-12-21')]);
    $this->travel(1)->minutes();
    descartarComoAntes($primera);
    ArmarListaPoceada::execute($diaria->id);
    fijarIndiceSorteado(0);
    sortear($diaria->refresh());

    $verificacion = VerificarAuditoria::execute(SorteoAudit::sole());

    expect(SorteoAudit::sole()->participants_pool_size)->toBe(1)
        ->and($verificacion['resultado'])->toBe(VerificarAuditoria::OK)
        ->and($verificacion['ganador'])->toBe(ticketVerificado(8));
});

it('verifies from the files the draws after a confirmation that discarded late tickets', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    subirYConfirmar($sorteo, [lineaVerificada(1, '2026-12-21'), lineaVerificada(2, '2026-12-21')], 'AQP_21.txt');
    fijarIndiceSorteado(0);
    sortear($diaria21->refresh());

    $segunda = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaVerificada(3, '2026-12-21'),
        lineaVerificada(4, '2026-12-22'),
        lineaVerificada(5, '2026-12-21'),
    ], 'AQP_22.txt'), $sorteo)->refresh();
    ConfirmarImportacionPoceada::execute($segunda, ['2026-12-21'], true);
    subirYConfirmar($sorteo, [lineaVerificada(3, '2026-12-22')], 'AQP_22_bis.txt');

    sortear($diaria22->refresh());
    sortear($final->refresh());

    $verificaciones = verificarSorteo($sorteo);

    expect(array_column($verificaciones, 'resultado'))->each->toBe(VerificarAuditoria::OK)
        ->and(SorteoAudit::query()->orderBy('id')->pluck('participants_pool_size')->all())->toBe([2, 2, 4])
        ->and(SorteoAudit::query()->latest('id')->first()->snapshot_data['importaciones'][1]['fechas_descartadas'])->toBe(['2026-12-21']);

    ImportLog::query()->whereKey($segunda->id)->update(['fechas_descartadas' => null]);
    $final = VerificarAuditoria::execute(SorteoAudit::query()->latest('id')->first());

    expect($final['resultado'])->toBe(VerificarAuditoria::DIFERENTE)
        ->and(resultadoDe($final, 'Archivos de las cargas'))->toBe(VerificarAuditoria::DIFERENTE)
        ->and($final['motivo'])->toContain("Las fechas descartadas al confirmar la carga {$segunda->id}");
});

it('verifies again after a reset, from the files', function () {
    $caso = promocionSorteada();
    $auditoria = SorteoAudit::query()->where('instancia_sorteo_id', $caso->diaria->id)->sole();
    $auditoria->forceFill(['anulada_en' => now()])->save();
    $auditoria->instanciaSorteo->ganadores()->delete();

    $verificacion = VerificarAuditoria::execute($auditoria->refresh());

    expect($verificacion['resultado'])->toBe(VerificarAuditoria::OK)
        ->and($verificacion['anulada_en'])->not->toBeNull()
        ->and($verificacion['avisos'][0])->toStartWith('Anulada por un reseteo el ')
        ->and(resultadoDe($verificacion, 'Ganador registrado'))->toBeNull();
})->skip(fn () => ! Schema::hasColumn('sorteo_audits', 'anulada_en'), 'Falta la columna sorteo_audits.anulada_en.');

it('verifies the draws of a padrón instance from its remaining list', function () {
    $caso = crearSorteo([1, 2], ['1001', '1002', '1003', '1004', '1005']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(3);
    sortear($caso->instancia);
    fijarIndiceSorteado(0);
    sortear($caso->instancia);
    fijarIndiceSorteado(2);
    sortear($caso->instancia);

    $verificaciones = VerificarAuditoria::varias(SorteoAudit::query()->orderBy('id')->get());

    expect(array_column($verificaciones, 'resultado'))->toBe([VerificarAuditoria::OK, VerificarAuditoria::OK, VerificarAuditoria::OK])
        ->and(array_column($verificaciones[0]['comprobaciones'], 'comprobacion'))->toBe(['Lista reconstruida (9.2)', 'Ganador registrado'])
        ->and($verificaciones[0]['avisos'][0])->toContain('El CSV del padrón no se guarda');

    $this->artisan('sorteo:verificar', ['--instancia' => $caso->instancia->id])
        ->expectsOutputToContain('3 auditoría(s): 3 OK')
        ->assertExitCode(0);
});

it('reports a padrón list altered after the draw as different', function () {
    $caso = crearSorteo([1, 1], ['1001', '1002', '1003', '1004']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(1);
    sortear($caso->instancia);
    ParticipanteSorteo::query()->where('carton_number', '!=', SorteoAudit::sole()->winning_carton_number)->firstOrFail()->delete();

    $verificacion = VerificarAuditoria::execute(SorteoAudit::sole());

    expect($verificacion['resultado'])->toBe(VerificarAuditoria::DIFERENTE)
        ->and($verificacion['motivo'])->toContain('N es 4 en la auditoría y 3 en la lista recalculada');
});

it('cannot rebuild a padrón list that was armed again after the draw', function () {
    $caso = crearSorteo([1, 1], ['1001', '1002', '1003']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(0);
    sortear($caso->instancia);
    $this->travel(1)->minutes();
    CleanParticipantesAction::execute($caso->instancia->id);

    $verificacion = VerificarAuditoria::execute(SorteoAudit::sole());

    expect($verificacion['resultado'])->toBe(VerificarAuditoria::NO_VERIFICABLE)
        ->and($verificacion['motivo'])->toContain('se volvió a armar');
});

it('rejects an ambiguous or empty request', function (array $argumentos) {
    $this->artisan('sorteo:verificar', $argumentos)
        ->expectsOutputToContain('Indica una auditoría')
        ->assertExitCode(2);
})->with([
    'nada' => [[]],
    'dos a la vez' => [['auditoria' => 1, '--sorteo' => 1]],
]);

it('reports an audit that does not exist', function () {
    $this->artisan('sorteo:verificar', ['auditoria' => 999])
        ->expectsOutputToContain('No existe la auditoría 999.')
        ->assertExitCode(2);
});
