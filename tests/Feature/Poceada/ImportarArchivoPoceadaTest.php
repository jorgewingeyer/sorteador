<?php

use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Enums\ImportStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Jobs\ProcesarBloquePoceada;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Errores con los que se rechaza la carga, o null si se aceptó.
 *
 * @return array<string, array<int, string>>|null
 */
function rechazoDeCargaPoceada(UploadedFile $archivo, Sorteo $sorteo): ?array
{
    try {
        ImportarArchivoPoceada::execute($archivo, $sorteo);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return null;
}

/**
 * Bloque armado a mano sobre un archivo cuyas líneas tienen todas el mismo largo (112 caracteres y CRLF por defecto).
 */
function bloquePoceadaManual(ImportLog $import, int $numero, int $primeraLinea, int $lineas, int $bytesPorLinea = 114): ProcesarBloquePoceada
{
    return new ProcesarBloquePoceada($import->id, $numero, ($primeraLinea - 1) * $bytesPorLinea, $primeraLinea, $lineas);
}

/**
 * Líneas válidas con id_ticket correlativos.
 *
 * @return array<int, string>
 */
function lineasConTicketsCorrelativos(int $desde, int $hasta): array
{
    return array_map(
        fn (int $numero): string => lineaPoceada(['id_ticket' => str_pad((string) $numero, 18, '0', STR_PAD_LEFT)]),
        range($desde, $hasta),
    );
}

it('processes a file into tickets waiting for confirmation', function () {
    $sorteo = sorteoPoceada();
    $archivo = archivoPoceada([
        lineaPoceada(['id_ticket' => '000000000000000001']),
        lineaPoceada(['id_ticket' => '000000000000000002', 'estado' => 'R', 'fecha' => '22122026']),
        lineaPoceada(['id_ticket' => '000000000000000003', 'estado' => 'A']),
        lineaPoceada(['id_ticket' => '000000000000000001']),
        substr(lineaPoceada(), 0, 50),
    ]);
    $contenido = file_get_contents($archivo->getRealPath());

    $import = ImportarArchivoPoceada::execute($archivo, $sorteo);

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->sorteo_id)->toBe($sorteo->id)
        ->and($import->file_name)->toBe('AQP.txt')
        ->and($import->file_size)->toBe(strlen($contenido))
        ->and($import->total_rows)->toBe(5)
        ->and($import->imported_rows)->toBe(2)
        ->and($import->skipped_rows)->toBe(3)
        ->and($import->processed_chunks)->toBe([1])
        ->and($import->resumen)->toEqual([
            'tickets' => 2,
            'anulados' => 1,
            'reimpresos' => 1,
            'vacias' => 0,
            'errores' => 1,
            'repetidos' => 1,
            'errores_por_motivo' => ['repetido' => 1, 'incompleta' => 1],
            'por_fecha' => ['2026-12-21' => 1, '2026-12-22' => 1],
            'ya_cargados_en' => [],
        ])
        ->and($import->error_log)->toBe([
            ['line' => 4, 'error' => 'Ticket repetido: ya figura en la línea 1.'],
            ['line' => 5, 'error' => 'Línea incompleta: tiene 50 caracteres y se necesitan 103.'],
        ])
        ->and($import->sha256)->toBe(hash('sha256', $contenido))
        ->and($import->archivo)->toBe("poceada/{$sorteo->id}/{$import->sha256}.txt");

    Storage::disk('local')->assertExists($import->archivo);
    expect(Storage::disk('local')->get($import->archivo))->toBe($contenido);

    $tickets = TicketPoceada::query()->orderBy('linea')->get()->map(fn (TicketPoceada $ticket): array => [
        $ticket->id_ticket, $ticket->linea, $ticket->estado, $ticket->fecha_venta->toDateString(), $ticket->import_log_id,
    ]);
    expect($tickets->all())->toBe([
        ['000000000000000001', 1, null, '2026-12-21', $import->id],
        ['000000000000000002', 2, 'R', '2026-12-22', $import->id],
    ]);
});

it('splits large files in blocks of 10,000 lines', function () {
    Queue::fake();

    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 10001)), sorteoPoceada());

    $bloques = Queue::pushed(ProcesarBloquePoceada::class);
    expect(ImportarArchivoPoceada::LINEAS_POR_BLOQUE)->toBe(10000)
        ->and($bloques->map(fn (ProcesarBloquePoceada $bloque): array => [
            $bloque->importLogId, $bloque->numero, $bloque->offset, $bloque->primeraLinea, $bloque->lineas, $bloque->afterCommit,
            $bloque->tries, $bloque->backoff,
        ])->all())->toBe([
            [$import->id, 1, 0, 1, 10000, true, 3, [5, 30]],
            [$import->id, 2, 10000 * 114, 10001, 1, true, 3, [5, 30]],
        ]);

    $bloques[1]->handle();

    expect($import->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and($import->imported_rows)->toBe(1)
        ->and($import->processed_chunks)->toBe([2]);

    $bloques[0]->handle();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->total_rows)->toBe(10001)
        ->and($import->imported_rows)->toBe(10001)
        ->and($import->skipped_rows)->toBe(0)
        ->and($import->processed_chunks)->toBe([2, 1])
        ->and($import->resumen['tickets'])->toBe(10001)
        ->and($import->resumen['por_fecha'])->toBe(['2026-12-21' => 10001])
        ->and($import->error_log)->toBe([])
        ->and(TicketPoceada::count())->toBe(10001)
        ->and(TicketPoceada::query()->where('id_ticket', '000000000000010000')->value('linea'))->toBe(10000)
        ->and(TicketPoceada::query()->where('id_ticket', '000000000000010001')->value('linea'))->toBe(10001);
});

it('reads the last line when the file has no trailing newline', function (string $separador) {
    $lineas = lineasConTicketsCorrelativos(1, 3);

    $import = ImportarArchivoPoceada::execute(archivoPoceada([implode($separador, $lineas)], fin: ''), sorteoPoceada());

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->total_rows)->toBe(3)
        ->and($import->imported_rows)->toBe(3)
        ->and($import->skipped_rows)->toBe(0)
        ->and(TicketPoceada::query()->orderBy('linea')->pluck('linea', 'id_ticket')->all())->toBe([
            '000000000000000001' => 1,
            '000000000000000002' => 2,
            '000000000000000003' => 3,
        ]);
})->with(['CRLF' => "\r\n", 'LF' => "\n"]);

it('rejects a ticket already loaded by another import', function () {
    $sorteo = sorteoPoceada();
    $anterior = cargaPoceada($sorteo, ['2026-12-20' => ['123456789012345678']]);
    cargaPoceada(sorteoPoceada(), ['2026-12-20' => ['000000000000000002']]);

    $import = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => '123456789012345678']),
        lineaPoceada(['id_ticket' => '000000000000000002']),
    ]), $sorteo);

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->imported_rows)->toBe(1)
        ->and($import->skipped_rows)->toBe(1)
        ->and($import->resumen)->toEqual([
            'tickets' => 1,
            'anulados' => 0,
            'reimpresos' => 0,
            'vacias' => 0,
            'errores' => 0,
            'repetidos' => 1,
            'errores_por_motivo' => ['repetido' => 1],
            'por_fecha' => ['2026-12-21' => 1],
            'ya_cargados_en' => [$anterior->id => 1],
        ])
        ->and($import->error_log)->toBe([['line' => 1, 'error' => 'Ticket repetido: ya está cargado en este sorteo.']])
        ->and($import->tickets()->pluck('id_ticket')->all())->toBe(['000000000000000002']);
});

it('points to the first line of a ticket repeated in another block of the same file', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => '000000000000000001']),
        lineaPoceada(['id_ticket' => '000000000000000002']),
        lineaPoceada(['id_ticket' => '000000000000000001']),
    ]), sorteoPoceada());

    bloquePoceadaManual($import, 1, 1, 2)->handle();
    bloquePoceadaManual($import, 2, 3, 1)->handle();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->imported_rows)->toBe(2)
        ->and($import->skipped_rows)->toBe(1)
        ->and($import->resumen['repetidos'])->toBe(1)
        ->and($import->error_log)->toBe([['line' => 3, 'error' => 'Ticket repetido: ya figura en la línea 1.']])
        ->and(TicketPoceada::count())->toBe(2);
});

it('rejects a sorteo of the padron modality', function () {
    $sorteo = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 1, 'is_active' => true]);

    expect(rechazoDeCargaPoceada(archivoPoceada([lineaPoceada()]), $sorteo))
        ->toBe(['file' => ['Este sorteo no es de modalidad Estímulo Poceada.']])
        ->and(ImportLog::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('rejects the same file twice unless the first was discarded', function () {
    $this->travelTo(Carbon::parse('2026-12-21 22:15:00'));
    $sorteo = sorteoPoceada();
    $lineas = [lineaPoceada()];
    $primera = ImportarArchivoPoceada::execute(archivoPoceada($lineas), $sorteo);
    $primera->refresh()->update(['status' => ImportStatus::Completada]);
    $this->travelTo(Carbon::parse('2026-12-22 08:00:00'));

    expect(rechazoDeCargaPoceada(archivoPoceada($lineas, 'otro-nombre.txt'), $sorteo))
        ->toBe(['file' => ['Este archivo ya está cargado (carga del 21/12/2026 22:15).']])
        ->and(rechazoDeCargaPoceada(archivoPoceada($lineas), sorteoPoceada()))->toBeNull()
        ->and(ImportLog::query()->where('sorteo_id', $sorteo->id)->count())->toBe(1);

    $primera->tickets()->delete();
    $primera->update(['status' => ImportStatus::Descartada]);

    $segunda = ImportarArchivoPoceada::execute(archivoPoceada($lineas), $sorteo);

    $segunda->refresh();
    expect($segunda->status)->toBe(ImportStatus::PorConfirmar)
        ->and($segunda->imported_rows)->toBe(1)
        ->and($segunda->sha256)->toBe($primera->sha256)
        ->and($segunda->archivo)->toBe($primera->archivo)
        ->and(ImportLog::query()->where('sorteo_id', $sorteo->id)->count())->toBe(2);
});

it('removes the tickets of a failed import so the same file can be loaded again', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-20' => ['999999999999999999']]);
    $lineas = lineasConTicketsCorrelativos(1, 10001);
    $primera = ImportarArchivoPoceada::execute(archivoPoceada($lineas), $sorteo);
    [$bloque1, $bloque2] = Queue::pushed(ProcesarBloquePoceada::class)->all();

    $bloque1->handle();

    expect($primera->tickets()->count())->toBe(10000);

    Storage::disk('local')->delete($primera->archivo);

    try {
        $bloque2->handle();
        $falla = null;
    } catch (RuntimeException $e) {
        $falla = $e;
    }

    expect($falla?->getMessage())->toBe('No se pudo abrir el archivo de la carga.');

    $bloque2->failed($falla);

    $primera->refresh();
    expect($primera->status)->toBe(ImportStatus::Fallida)
        ->and($primera->tickets()->count())->toBe(0)
        ->and($primera->error_log)->toBe([['type' => 'exception', 'line' => 0, 'error' => 'No se pudo abrir el archivo de la carga. Vuelve a subirlo; si se repite, avisa al administrador.']])
        ->and(TicketPoceada::query()->where('id_ticket', '999999999999999999')->exists())->toBeTrue();

    $segunda = ImportarArchivoPoceada::execute(archivoPoceada($lineas), $sorteo);
    Queue::pushed(ProcesarBloquePoceada::class, fn (ProcesarBloquePoceada $bloque): bool => $bloque->importLogId === $segunda->id)
        ->each->handle();

    $segunda->refresh();
    expect($segunda->status)->toBe(ImportStatus::PorConfirmar)
        ->and($segunda->sha256)->toBe($primera->sha256)
        ->and($segunda->imported_rows)->toBe(10001)
        ->and($segunda->skipped_rows)->toBe(0)
        ->and($segunda->resumen['repetidos'])->toBe(0)
        ->and($segunda->error_log)->toBe([])
        ->and($segunda->tickets()->count())->toBe(10001);
});

it('leaves an import that is no longer processing untouched when a late block fails', function () {
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 3)), sorteoPoceada());

    bloquePoceadaManual($import, 1, 1, 3)->failed(new RuntimeException('Falla tardía.'));

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->error_log)->toBe([])
        ->and($import->tickets()->count())->toBe(3);
});

it('locks the sorteo before the import inside the block', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 3)), sorteoPoceada());

    DB::enableQueryLog();
    Queue::pushed(ProcesarBloquePoceada::class)->first()->handle();
    $consultas = collect(DB::getQueryLog())->pluck('query')->values();

    $sorteo = $consultas->search(fn (string $consulta): bool => str_contains($consulta, 'from "sorteos"'));
    $carga = $consultas->search(fn (string $consulta, int $indice): bool => $indice > $sorteo && str_contains($consulta, 'from "import_logs"'));
    $insercion = $consultas->search(fn (string $consulta): bool => str_starts_with($consulta, 'insert into "tickets_poceada"'));

    expect($sorteo)->toBeInt()
        ->and($carga)->toBeGreaterThan($sorteo)
        ->and($insercion)->toBeGreaterThan($carga)
        ->and($import->refresh()->status)->toBe(ImportStatus::PorConfirmar);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$sorteo])->toEndWith('for share')
            ->and($consultas[$carga])->toEndWith('for update');
    }
});

it('rejects a new upload once the final has winners', function () {
    $sorteo = sorteoPoceada();
    $final = finalPoceada($sorteo);
    $ticket = cargaPoceada($sorteo, ['2026-12-20' => ['000000000000000009']])->tickets()->sole();
    Ganador::create([
        'instancia_sorteo_id' => $final->id,
        'carton_number' => $ticket->id_ticket,
        'premio_instancia_id' => $final->premiosInstancia()->sole()->id,
        'winning_position' => 1,
        'ticket_poceada_id' => $ticket->id,
    ]);

    expect(rechazoDeCargaPoceada(archivoPoceada([lineaPoceada()]), $sorteo))
        ->toBe(['file' => ['La final ya tiene ganadores: no se pueden sumar tickets.']])
        ->and(ImportLog::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('reports a file whose lines end only in a carriage return instead of reading its first ticket', function () {
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 100), fin: "\r"), sorteoPoceada());

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->total_rows)->toBe(1)
        ->and($import->imported_rows)->toBe(0)
        ->and($import->skipped_rows)->toBe(1)
        ->and($import->resumen['errores'])->toBe(1)
        ->and($import->resumen['errores_por_motivo'])->toBe(['fin_de_linea' => 1])
        ->and($import->error_log)->toBe([
            ['line' => 1, 'error' => 'Fin de línea inválido: hay un retorno de carro (\\r) dentro de la línea. Cada ticket va en su propia línea, terminada en \\r\\n o \\n.'],
        ])
        ->and(TicketPoceada::count())->toBe(0);
});

it('reports a line longer than the record instead of cutting it', function () {
    $import = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => '000000000000000001']),
        substr(lineaPoceada(['id_ticket' => '000000000000000002']), 0, 103).'   7',
        lineaPoceada(['id_ticket' => '000000000000000003']).str_repeat(' ', 9000),
        lineaPoceada(['id_ticket' => '000000000000000004']),
    ]), sorteoPoceada());

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->total_rows)->toBe(4)
        ->and($import->imported_rows)->toBe(2)
        ->and($import->skipped_rows)->toBe(2)
        ->and($import->resumen['errores_por_motivo'])->toBe(['longitud' => 2])
        ->and($import->error_log)->toBe([
            ['line' => 2, 'error' => 'Línea más larga que el registro: tiene 107 caracteres y después del carácter 103 solo puede haber espacios.'],
            ['line' => 3, 'error' => 'Línea demasiado larga: tiene más de 1024 caracteres.'],
        ])
        ->and($import->tickets()->orderBy('linea')->pluck('linea', 'id_ticket')->all())->toBe([
            '000000000000000001' => 1,
            '000000000000000004' => 4,
        ]);
});

it('rejects a second upload while another one is processing or waiting', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $primera = ImportarArchivoPoceada::execute(archivoPoceada([lineaPoceada()]), $sorteo);
    $otroArchivo = fn (): UploadedFile => archivoPoceada([lineaPoceada(['id_ticket' => '000000000000000009'])]);
    $mensaje = ['file' => ['Hay otro archivo en proceso o sin confirmar. Confírmalo o descártalo antes de cargar otro.']];

    expect($primera->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and(rechazoDeCargaPoceada($otroArchivo(), $sorteo))->toBe($mensaje);

    $primera->update(['status' => ImportStatus::PorConfirmar]);

    expect(rechazoDeCargaPoceada($otroArchivo(), $sorteo))->toBe($mensaje)
        ->and(ImportLog::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([$primera->archivo]);
    Queue::assertPushed(ProcesarBloquePoceada::class, 1);
});

it('rejects an empty file but processes a file of blank lines', function () {
    $sorteo = sorteoPoceada();

    expect(rechazoDeCargaPoceada(archivoPoceada([]), $sorteo))->toBe(['file' => ['El archivo está vacío.']])
        ->and(ImportLog::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $import = ImportarArchivoPoceada::execute(archivoPoceada(['', '   ']), $sorteo);

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->total_rows)->toBe(2)
        ->and($import->imported_rows)->toBe(0)
        ->and($import->skipped_rows)->toBe(2)
        ->and($import->resumen)->toEqual([...ImportarArchivoPoceada::RESUMEN_INICIAL, 'vacias' => 2])
        ->and($import->error_log)->toBe([]);
});

it('ignores a block delivered twice', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 3)), sorteoPoceada());
    $bloque = bloquePoceadaManual($import, 1, 1, 2);

    $bloque->handle();
    $bloque->handle();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Procesando)
        ->and($import->imported_rows)->toBe(2)
        ->and($import->skipped_rows)->toBe(0)
        ->and($import->processed_chunks)->toBe([1])
        ->and($import->resumen['tickets'])->toBe(2)
        ->and($import->resumen['repetidos'])->toBe(0)
        ->and($import->error_log)->toBe([])
        ->and(TicketPoceada::count())->toBe(2);

    bloquePoceadaManual($import, 2, 3, 1)->handle();

    expect($import->refresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->imported_rows)->toBe(3)
        ->and($import->processed_chunks)->toBe([1, 2]);
});

it('skips a block that arrives after the import was discarded', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 3)), sorteoPoceada());
    $import->refresh()->update(['status' => ImportStatus::Descartada]);

    Queue::pushed(ProcesarBloquePoceada::class)->each->handle();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Descartada)
        ->and($import->imported_rows)->toBe(0)
        ->and($import->skipped_rows)->toBe(0)
        ->and($import->processed_chunks)->toBe([])
        ->and($import->resumen)->toEqual(ImportarArchivoPoceada::RESUMEN_INICIAL)
        ->and(TicketPoceada::count())->toBe(0);
});

it('keeps at most 500 error details', function () {
    $incompleta = substr(lineaPoceada(), 0, 50);

    $import = ImportarArchivoPoceada::execute(archivoPoceada(array_fill(0, 600, $incompleta)), sorteoPoceada());

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->imported_rows)->toBe(0)
        ->and($import->skipped_rows)->toBe(600)
        ->and($import->resumen['errores'])->toBe(600)
        ->and($import->resumen['errores_por_motivo'])->toBe(['incompleta' => 600])
        ->and($import->resumen['por_fecha'])->toBe([])
        ->and($import->error_log)->toHaveCount(500)
        ->and(array_column($import->error_log, 'line'))->toBe(range(1, 500))
        ->and($import->error_log[499])->toBe(['line' => 500, 'error' => 'Línea incompleta: tiene 50 caracteres y se necesitan 103.']);
});

it('keeps at most 500 error details across blocks', function () {
    Queue::fake();
    $incompleta = substr(lineaPoceada(), 0, 50);
    $import = ImportarArchivoPoceada::execute(archivoPoceada(array_fill(0, 600, $incompleta)), sorteoPoceada());

    bloquePoceadaManual($import, 1, 1, 300, 52)->handle();

    expect($import->refresh()->error_log)->toHaveCount(300);

    bloquePoceadaManual($import, 2, 301, 300, 52)->handle();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->resumen['errores'])->toBe(600)
        ->and($import->error_log)->toHaveCount(500)
        ->and(array_column($import->error_log, 'line'))->toBe(range(1, 500));
});

it('marks the import as failed when a block cannot read its file', function () {
    $sorteo = sorteoPoceada();
    $import = ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'AQP.txt',
        'status' => ImportStatus::Procesando,
        'total_rows' => 1,
        'archivo' => "poceada/{$sorteo->id}/inexistente.txt",
        'resumen' => ImportarArchivoPoceada::RESUMEN_INICIAL,
    ]);

    expect(fn () => ProcesarBloquePoceada::dispatchSync($import->id, 1, 0, 1, 1))
        ->toThrow(RuntimeException::class, 'No se pudo abrir el archivo de la carga.');

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Fallida)
        ->and($import->error_log)->toBe([['type' => 'exception', 'line' => 0, 'error' => 'No se pudo abrir el archivo de la carga. Vuelve a subirlo; si se repite, avisa al administrador.']])
        ->and(TicketPoceada::count())->toBe(0);
});

it('shows a fixed message without internal details when a block fails for a reason other than the file', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $import = ImportarArchivoPoceada::execute(archivoPoceada([lineaPoceada()]), $sorteo);

    bloquePoceadaManual($import, 1, 1, 1)->failed(new RuntimeException('SQLSTATE[08006] host=10.0.0.5 password authentication failed'));

    expect($import->refresh()->status)->toBe(ImportStatus::Fallida)
        ->and($import->error_log)->toBe([['type' => 'exception', 'line' => 0, 'error' => ProcesarBloquePoceada::CARGA_FALLIDA]]);
});

it('rebuilds the lists that were waiting for an import that failed', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $import = ImportarArchivoPoceada::execute(archivoPoceada([lineaPoceada()]), $sorteo);

    // Mientras la carga está en proceso, el armado no arma nada: espera a que termine
    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(0)
        ->and($diaria->refresh()->lista_armada_en)->toBeNull();

    bloquePoceadaManual($import, 1, 1, 1)->failed(new RuntimeException('Falla de la cola'));

    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null);

    expect(ArmarListaPoceada::pendientes($sorteo->id))->toBe(1)
        ->and($diaria->refresh()->lista_armada_en)->not->toBeNull();
});

it('does not touch nor rebuild anything when the failed import is no longer processing', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $import = cargaPoceada($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

    bloquePoceadaManual($import, 1, 1, 1)->failed(new RuntimeException('Tarde'));

    expect($import->refresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->tickets()->count())->toBe(1);
    Queue::assertNothingPushed();
});
