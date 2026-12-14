<?php

use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Sistema\DepurarArchivosPoceada;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Sube el archivo con los tickets dados (vendidos el 21/12/2026) y lo procesa la cola (sync).
 *
 * @param  array<int, int>  $tickets
 */
function cargaSubida(Sorteo $sorteo, array $tickets): ImportLog
{
    $lineas = array_map(fn (int $ticket): string => lineaPoceada(['id_ticket' => str_pad((string) $ticket, 18, '0', STR_PAD_LEFT)]), $tickets);

    return ImportarArchivoPoceada::execute(archivoPoceada($lineas), $sorteo)->refresh();
}

function marcarFallida(ImportLog $carga): ImportLog
{
    $carga->tickets()->delete();
    $carga->update(['status' => ImportStatus::Fallida]);

    return $carga;
}

it('deletes the files of discarded and failed loads and reports the bytes freed', function () {
    $sorteo = sorteoPoceada();
    $descartada = cargaSubida($sorteo, [1, 2]);
    DescartarImportacionPoceada::execute($descartada);
    $this->travel(1)->minutes();
    $fallida = marcarFallida(cargaSubida($sorteo, [3]));
    $vigente = cargaSubida($sorteo, [4]);
    $bytes = Storage::disk('local')->size($descartada->archivo) + Storage::disk('local')->size($fallida->archivo);

    $this->artisan('poceada:depurar-archivos')
        ->expectsOutputToContain($descartada->archivo)
        ->expectsOutputToContain("({$bytes} bytes)")
        ->expectsOutputToContain('No se borró ninguna fila de la base.')
        ->assertExitCode(0);

    Storage::disk('local')->assertMissing([$descartada->archivo, $fallida->archivo]);
    Storage::disk('local')->assertExists($vigente->archivo);
    expect(ImportLog::count())->toBe(3);
});

it('only reports what it would delete with --dry-run', function () {
    $sorteo = sorteoPoceada();
    $descartada = cargaSubida($sorteo, [1]);
    DescartarImportacionPoceada::execute($descartada);

    $this->artisan('poceada:depurar-archivos', ['--dry-run' => true])
        ->expectsOutputToContain('Se borrarían')
        ->expectsOutputToContain($descartada->archivo)
        ->assertExitCode(0);

    Storage::disk('local')->assertExists($descartada->archivo);
});

it('keeps a file that the same content uploaded again still uses', function () {
    $sorteo = sorteoPoceada();
    $descartada = cargaSubida($sorteo, [1, 2]);
    DescartarImportacionPoceada::execute($descartada);
    $otraVez = cargaSubida($sorteo, [1, 2]);

    $resultado = DepurarArchivosPoceada::execute();

    expect($otraVez->archivo)->toBe($descartada->archivo)
        ->and($resultado['borrados'])->toBe([])
        ->and($resultado['conservados'][0]['motivo'])->toBe("Lo usa la carga {$otraVez->id}, que está por_confirmar.");
    Storage::disk('local')->assertExists($descartada->archivo);
});

it('keeps a file cited by an audit, even an annulled one', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $carga = cargaSubida($sorteo, [1, 2]);
    ConfirmarImportacionPoceada::execute($carga);
    fijarIndiceSorteado(0);
    sortear($diaria->refresh());
    if (Schema::hasColumn('sorteo_audits', 'anulada_en')) {
        SorteoAudit::sole()->forceFill(['anulada_en' => now()])->save();
    }
    $diaria->ganadores()->delete();
    $carga->refresh()->update(['status' => ImportStatus::Descartada, 'descartada_en' => now()]);

    $resultado = DepurarArchivosPoceada::execute();

    expect($resultado['borrados'])->toBe([])
        ->and($resultado['conservados'][0]['motivo'])->toBe("Una auditoría cita la carga {$carga->id}: se necesita para verificar ese sorteo.");
    Storage::disk('local')->assertExists($carga->archivo);
});

it('keeps the file of a load discarded after a later one was uploaded', function () {
    $sorteo = sorteoPoceada();
    $primera = cargaSubida($sorteo, [7]);
    ConfirmarImportacionPoceada::execute($primera);
    $this->travel(1)->minutes();
    $segunda = cargaSubida($sorteo, [7, 8]);
    $this->travel(1)->minutes();
    $primera->tickets()->delete();
    $primera->refresh()->update(['status' => ImportStatus::Descartada, 'descartada_en' => now()]);

    $resultado = DepurarArchivosPoceada::execute();

    expect($resultado['borrados'])->toBe([])
        ->and($resultado['conservados'][0]['motivo'])->toBe("La carga {$primera->id} se descartó después de subirse otra: se necesita para verificar los tickets repetidos.");
    Storage::disk('local')->assertExists([$primera->archivo, $segunda->archivo]);
});

it('reports when there is nothing to delete', function () {
    $this->artisan('poceada:depurar-archivos')
        ->expectsOutputToContain('No hay archivos para borrar.')
        ->assertExitCode(0);
});
