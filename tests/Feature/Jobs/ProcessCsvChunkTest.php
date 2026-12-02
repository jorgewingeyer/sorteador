<?php

use App\Enums\ImportStatus;
use App\Jobs\ProcessCsvChunk;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;

/**
 * @return array<int, array<string, string|int|null>>
 */
function csvRows(int $from, int $to): array
{
    return array_map(fn (int $carton): array => [
        'dni' => '99999999',
        'nombre' => 'Prueba',
        'apellido' => 'Test',
        'nro_carton' => (string) $carton,
        '_source_line' => $carton + 1,
    ], range($from, $to));
}

function importLogFor(Sorteo $sorteo, int $totalRows, ImportStatus $status = ImportStatus::Procesando): ImportLog
{
    return ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'padron.csv',
        'file_size' => 100,
        'total_rows' => $totalRows,
        'imported_rows' => 0,
        'skipped_rows' => 0,
        'error_log' => [],
        'status' => $status,
    ]);
}

beforeEach(function () {
    $this->sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
});

it('checks that the sorteo exists once per chunk instead of once per row', function () {
    $log = importLogFor($this->sorteo, 50);
    $job = new ProcessCsvChunk(csvRows(1, 50), $this->sorteo->id, $log->id);

    DB::enableQueryLog();
    $job->handle();
    $sorteoQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'from "sorteos"'));

    expect($sorteoQueries)->toHaveCount(1)
        ->and(Inscripto::count())->toBe(50);
});

it('keeps the import in process until every row was handled', function () {
    $log = importLogFor($this->sorteo, 20);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and($log->imported_rows)->toBe(10);

    (new ProcessCsvChunk(csvRows(11, 20), $this->sorteo->id, $log->id))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($log->imported_rows)->toBe(20);
});

it('counts invalid rows so the import can still complete', function () {
    $log = importLogFor($this->sorteo, 3);
    $rows = csvRows(1, 3);
    $rows[1]['nro_carton'] = '';

    (new ProcessCsvChunk($rows, $this->sorteo->id, $log->id))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($log->imported_rows)->toBe(2)
        ->and($log->skipped_rows)->toBe(1)
        ->and($log->error_log[0]['type'])->toBe('validation');
});

it('rolls back the inserted rows when the import log cannot be updated', function () {
    $log = importLogFor($this->sorteo, 10);
    ImportLog::updating(fn () => throw new RuntimeException('fallo de base'));

    expect(fn () => (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id))->handle())
        ->toThrow(RuntimeException::class, 'fallo de base');

    expect(Inscripto::count())->toBe(0);
});

it('does nothing when the import is no longer in process', function (ImportStatus $status) {
    $log = importLogFor($this->sorteo, 10, $status);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id))->handle();

    expect(Inscripto::count())->toBe(0)
        ->and($log->refresh()->status)->toBe($status)
        ->and($log->imported_rows)->toBe(0);
})->with([
    'fallida' => ImportStatus::Fallida,
    'completada' => ImportStatus::Completada,
]);

it('fails with a clear message when the sorteo no longer exists', function () {
    $log = importLogFor($this->sorteo, 10);
    $job = new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id);
    $this->sorteo->delete();

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'El sorteo ya no existe');
});

it('marks the import as failed when the job fails', function () {
    $log = importLogFor($this->sorteo, 10);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id))->failed(new RuntimeException('se cayó la base'));

    expect($log->refresh()->status)->toBe(ImportStatus::Fallida)
        ->and($log->error_log[0]['error'])->toBe('se cayó la base');
});
