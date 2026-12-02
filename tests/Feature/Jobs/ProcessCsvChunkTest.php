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
    $job = new ProcessCsvChunk(csvRows(1, 50), $this->sorteo->id, $log->id, 1);

    DB::enableQueryLog();
    $job->handle();
    $sorteoQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'from "sorteos"'));

    expect($sorteoQueries)->toHaveCount(1)
        ->and(Inscripto::count())->toBe(50);
});

it('keeps the import in process until every row was handled', function () {
    $log = importLogFor($this->sorteo, 20);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and($log->imported_rows)->toBe(10);

    (new ProcessCsvChunk(csvRows(11, 20), $this->sorteo->id, $log->id, 2))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($log->imported_rows)->toBe(20);
});

it('counts invalid rows so the import can still complete', function () {
    $log = importLogFor($this->sorteo, 3);
    $rows = csvRows(1, 3);
    $rows[1]['nro_carton'] = '';

    (new ProcessCsvChunk($rows, $this->sorteo->id, $log->id, 1))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Completada)
        ->and($log->imported_rows)->toBe(2)
        ->and($log->skipped_rows)->toBe(1)
        ->and($log->error_log[0]['type'])->toBe('validation');
});

it('rolls back the inserted rows when the import log cannot be updated', function () {
    $log = importLogFor($this->sorteo, 10);
    ImportLog::updating(fn () => throw new RuntimeException('fallo de base'));

    expect(fn () => (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1))->handle())
        ->toThrow(RuntimeException::class, 'fallo de base');

    expect(Inscripto::count())->toBe(0);
});

it('does nothing when the import is no longer in process', function (ImportStatus $status) {
    $log = importLogFor($this->sorteo, 10, $status);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1))->handle();

    expect(Inscripto::count())->toBe(0)
        ->and($log->refresh()->status)->toBe($status)
        ->and($log->imported_rows)->toBe(0);
})->with([
    'fallida' => ImportStatus::Fallida,
    'completada' => ImportStatus::Completada,
]);

it('fails with a clear message when the sorteo no longer exists', function () {
    $log = importLogFor($this->sorteo, 10);
    $job = new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1);
    $this->sorteo->delete();

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'El sorteo ya no existe');
});

it('marks the import as failed when the job fails', function () {
    $log = importLogFor($this->sorteo, 10);

    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1))->failed(new RuntimeException('se cayó la base'));

    expect($log->refresh()->status)->toBe(ImportStatus::Fallida)
        ->and($log->error_log[0]['error'])->toBe('se cayó la base');
});

it('counts a chunk only once when the queue delivers it twice', function () {
    $log = importLogFor($this->sorteo, 30);

    (new ProcessCsvChunk(csvRows(1, 20), $this->sorteo->id, $log->id, 1))->handle();
    (new ProcessCsvChunk(csvRows(1, 20), $this->sorteo->id, $log->id, 1))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and($log->imported_rows)->toBe(20)
        ->and($log->skipped_rows)->toBe(0);

    (new ProcessCsvChunk(csvRows(21, 30), $this->sorteo->id, $log->id, 2))->handle();

    expect($log->refresh()->status)->toBe(ImportStatus::Completada)
        ->and(Inscripto::where('import_log_id', $log->id)->count())->toBe(30);
});

it('updates the personal data corrected in a newer padron', function () {
    $fila = csvRows(1, 1);
    (new ProcessCsvChunk($fila, $this->sorteo->id, importLogFor($this->sorteo, 1)->id, 1))->handle();

    $fila[0]['nombre'] = 'Corregido';
    $fila[0]['tel'] = '3624000000';
    $fila[0]['localidad'] = 'Resistencia';
    $fila[0]['provincia'] = 'Chaco';
    $log = importLogFor($this->sorteo, 1);
    (new ProcessCsvChunk($fila, $this->sorteo->id, $log->id, 1))->handle();

    expect(Inscripto::sole())
        ->full_name->toBe('Corregido Test')
        ->phone->toBe('3624000000')
        ->location->toBe('Resistencia')
        ->province->toBe('Chaco')
        ->and($log->refresh()->imported_rows)->toBe(0)
        ->and($log->skipped_rows)->toBe(1);
});

it('keeps the contact data when the newer padron leaves it empty', function () {
    $fila = csvRows(1, 1);
    $fila[0]['tel'] = '3624000000';
    $fila[0]['provincia'] = 'Chaco';
    (new ProcessCsvChunk($fila, $this->sorteo->id, importLogFor($this->sorteo, 1)->id, 1))->handle();

    (new ProcessCsvChunk(csvRows(1, 1), $this->sorteo->id, importLogFor($this->sorteo, 1)->id, 1))->handle();

    expect(Inscripto::sole())->phone->toBe('3624000000')->province->toBe('Chaco');
});

it('tells apart new rows from existing ones that share the carton', function () {
    (new ProcessCsvChunk(csvRows(1, 5), $this->sorteo->id, importLogFor($this->sorteo, 5)->id, 1))->handle();

    $filas = csvRows(4, 8);
    $filas[] = [...csvRows(1, 1)[0], 'dni' => '11111111'];
    $log = importLogFor($this->sorteo, 6);
    (new ProcessCsvChunk($filas, $this->sorteo->id, $log->id, 1))->handle();

    expect($log->refresh()->imported_rows)->toBe(4)
        ->and($log->skipped_rows)->toBe(2)
        ->and(Inscripto::count())->toBe(9);
});

it('does not count the whole padron on every chunk', function () {
    $log = importLogFor($this->sorteo, 10);

    DB::enableQueryLog();
    (new ProcessCsvChunk(csvRows(1, 10), $this->sorteo->id, $log->id, 1))->handle();

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'count(*)')))->toBeEmpty();
});
