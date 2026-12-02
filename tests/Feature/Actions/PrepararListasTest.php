<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Participantes\PrepararListas;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Jobs\ProcessCsvChunk;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Queue;

function instanciaPendiente(Sorteo $sorteo, string $nombre = 'Otra'): InstanciaSorteo
{
    return InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => $nombre,
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
}

function cartones(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
}

/**
 * @param  array<int, string>  $cartones
 */
function importarCsv(Sorteo $sorteo, array $cartones): ImportLog
{
    $import = ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'nuevo.csv',
        'total_rows' => count($cartones),
        'imported_rows' => 0,
        'skipped_rows' => 0,
        'error_log' => [],
        'status' => ImportStatus::Procesando,
    ]);

    $filas = array_map(fn (string $carton): array => [
        'dni' => "9{$carton}",
        'nombre' => 'Prueba',
        'apellido' => 'Test',
        'nro_carton' => $carton,
        '_source_line' => 2,
    ], $cartones);

    (new ProcessCsvChunk($filas, $sorteo->id, $import->id, 1))->handle();

    return $import->refresh();
}

it('prepares the list of every pending instance when an import is completed', function () {
    $caso = crearSorteo(cartones: ['1001']);
    $otra = instanciaPendiente($caso->sorteo);

    $import = importarCsv($caso->sorteo, ['2001', '2002']);

    expect(cartones($caso->instancia))->toBe(['2001', '2002'])
        ->and(cartones($otra))->toBe(['2001', '2002'])
        ->and($caso->instancia->refresh()->import_log_id)->toBe($import->id)
        ->and($otra->refresh()->import_log_id)->toBe($import->id);
});

it('queues the preparation only when the import is completed', function () {
    Queue::fake();
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    $import = ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'x.csv', 'total_rows' => 2, 'imported_rows' => 0, 'skipped_rows' => 0, 'error_log' => [], 'status' => ImportStatus::Procesando]);
    $fila = fn (string $carton): array => ['dni' => "9{$carton}", 'nombre' => 'P', 'apellido' => 'T', 'nro_carton' => $carton, '_source_line' => 2];

    (new ProcessCsvChunk([$fila('1')], $sorteo->id, $import->id, 1))->handle();
    Queue::assertNothingPushed();

    (new ProcessCsvChunk([$fila('2')], $sorteo->id, $import->id, 2))->handle();
    Queue::assertPushed(PrepararListasDeSorteo::class, fn ($job) => $job->sorteoId === $sorteo->id);
});

it('does not touch an instance that already has winners', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $lista = cartones($caso->instancia);

    importarCsv($caso->sorteo, ['2001']);

    expect(cartones($caso->instancia))->toBe($lista)
        ->and($caso->instancia->refresh()->import_log_id)->toBe($caso->import->id);
});

it('does not touch finished instances', function () {
    $caso = crearSorteo();
    $caso->instancia->update(['estado' => InstanciaStatus::Finalizada]);

    expect(PrepararListas::execute($caso->sorteo->id))->toBe(0)
        ->and(cartones($caso->instancia))->toBe([]);
});

it('does not rebuild a list that is already up to date', function () {
    $caso = crearSorteo();

    expect(PrepararListas::execute($caso->sorteo->id))->toBe(1);
    $ids = ParticipanteSorteo::pluck('id')->all();

    expect(PrepararListas::execute($caso->sorteo->id))->toBe(0)
        ->and(ParticipanteSorteo::pluck('id')->all())->toBe($ids);
});

it('does nothing without a completed import', function (?ImportStatus $status) {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    $instancia = instanciaPendiente($sorteo);

    if ($status) {
        ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'x.csv', 'total_rows' => 1, 'status' => $status]);
    }

    expect(PrepararListas::execute($sorteo->id))->toBe(0)
        ->and($instancia->refresh()->import_log_id)->toBeNull();
})->with([
    'sin padrón' => [null],
    'en proceso' => [ImportStatus::Procesando],
    'incompleto' => [ImportStatus::Fallida],
]);

it('leaves out of the list the cartones that already won in the sorteo', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(0);
    sortear($caso->instancia);
    $otra = instanciaPendiente($caso->sorteo);

    PrepararListas::execute($caso->sorteo->id);

    expect(cartones($otra))->toBe(['1002']);
});

it('prepares the list of a new instance', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);

    $nueva = StoreInstanciaSorteo::execute([
        'sorteo_id' => $caso->sorteo->id,
        'nombre' => 'Nueva',
        'fecha_ejecucion' => now()->format('Y-m-d\TH:i'),
    ]);

    expect(cartones($nueva))->toBe(['1001', '1002']);
});

it('keeps preparing the other instances when one fails', function () {
    $caso = crearSorteo(cartones: ['1001']);
    $otra = instanciaPendiente($caso->sorteo);
    $fallida = $caso->instancia->id;
    InstanciaSorteo::updating(function (InstanciaSorteo $instancia) use ($fallida): void {
        if ($instancia->id === $fallida) {
            throw new RuntimeException('fallo de base');
        }
    });

    expect(PrepararListas::execute($caso->sorteo->id))->toBe(1)
        ->and(cartones($caso->instancia))->toBe([])
        ->and(cartones($otra))->toBe(['1001']);
});
