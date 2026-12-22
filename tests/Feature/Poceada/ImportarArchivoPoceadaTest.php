<?php

use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Poceada\ResumenImportacionPoceada;
use App\Enums\ImportStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Jobs\ProcesarBloquePoceada;
use App\Jobs\SincronizarAgenciasAlCargar;
use App\Models\Agencia;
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

it('stores every field of each ticket', function () {
    Carbon::setTestNow('2026-12-21 22:30:15');
    $sorteo = sorteoPoceada();

    $import = ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => '123456789012345678', 'estado' => 'R', 'fecha' => '22122026', 'hora' => '235958']),
        lineaPoceada(['zona' => '9', 'agencia' => '120', 'subagencia' => '07', 'terminal' => '000000000099', 'nro_sorteo' => '99999', 'id_transaccion' => '9999999999', 'id_ticket' => '000000000000000007', 'importe' => '999999999', 'cantidad' => '12']),
    ]), $sorteo);

    $filas = DB::table('tickets_poceada')->orderBy('linea')->get()
        ->map(fn (object $fila): array => collect((array) $fila)->except('id')->map(fn ($valor) => $valor === null ? null : (string) $valor)->all())
        ->all();

    expect($filas)->toBe([
        [
            'sorteo_id' => (string) $sorteo->id, 'import_log_id' => (string) $import->id, 'id_ticket' => '123456789012345678',
            'fecha_venta' => '2026-12-22', 'vendido_en' => '2026-12-22 23:59:58', 'zona' => '1', 'agencia' => '2', 'subagencia' => '4',
            'terminal' => '000010141072', 'nro_sorteo' => '2400', 'id_transaccion' => '0000000001', 'importe_centavos' => '150000',
            'cantidad_apuestas' => '1', 'estado' => 'R', 'linea' => '1', 'created_at' => '2026-12-21 22:30:15',
            'localidad' => null,
        ],
        [
            'sorteo_id' => (string) $sorteo->id, 'import_log_id' => (string) $import->id, 'id_ticket' => '000000000000000007',
            'fecha_venta' => '2026-12-21', 'vendido_en' => '2026-12-21 10:15:00', 'zona' => '9', 'agencia' => '120', 'subagencia' => '7',
            'terminal' => '000000000099', 'nro_sorteo' => '99999', 'id_transaccion' => '9999999999', 'importe_centavos' => '999999999',
            'cantidad_apuestas' => '12', 'estado' => null, 'linea' => '2', 'created_at' => '2026-12-21 22:30:15',
            'localidad' => null,
        ],
    ]);
});

it('gives each ticket the locality of its agency and subagency and reports the points of sale the catalog lacks', function () {
    Agencia::factory()->create(['agencia' => 2, 'subagencia' => 4, 'zona' => 1, 'localidad' => 'RESISTENCIA']);
    $sorteo = sorteoPoceada();

    // Con el servicio sin configurar (como en las pruebas) la actualización del catálogo no frena la carga
    ImportarArchivoPoceada::execute(archivoPoceada([
        lineaPoceada(['id_ticket' => '000000000000000001']),
        lineaPoceada(['id_ticket' => '000000000000000002', 'zona' => '4']),
        lineaPoceada(['id_ticket' => '000000000000000003', 'agencia' => '635', 'subagencia' => '03']),
        lineaPoceada(['id_ticket' => '000000000000000004', 'agencia' => '635', 'subagencia' => '03']),
        lineaPoceada(['id_ticket' => '000000000000000005', 'agencia' => '120', 'subagencia' => '07']),
    ]), $sorteo);

    expect(TicketPoceada::query()->orderBy('linea')->pluck('localidad')->all())->toBe(['RESISTENCIA', 'RESISTENCIA', null, null, null])
        ->and(collect(ResumenImportacionPoceada::execute($sorteo))->sole()['sin_localidad'])->toBe([
            'tickets' => 3,
            'puntos' => 2,
            'detalle' => [
                ['agencia' => 635, 'subagencia' => 3, 'tickets' => 2],
                ['agencia' => 120, 'subagencia' => 7, 'tickets' => 1],
            ],
        ]);
});

it('completes at the end of the import the tickets of points of sale added to the catalog meanwhile', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 10001)), sorteoPoceada());
    $bloques = Queue::pushed(ProcesarBloquePoceada::class);

    $bloques[0]->handle();
    Agencia::factory()->create(['agencia' => 2, 'subagencia' => 4, 'localidad' => 'FONTANA']);
    $bloques[1]->handle();

    expect($import->refresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and(TicketPoceada::query()->whereNull('localidad')->count())->toBe(0);
});

it('queues the update of the agencies before the blocks of the file', function () {
    config()->set('queue.default', 'database');

    ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 10001)), sorteoPoceada());

    expect(DB::table('jobs')->orderBy('id')->pluck('payload')->map(fn (string $payload): string => json_decode($payload, true)['displayName'])->all())
        ->toBe([SincronizarAgenciasAlCargar::class, ProcesarBloquePoceada::class, ProcesarBloquePoceada::class]);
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

/**
 * Bloques de un recorrido línea por línea con ImportarArchivoPoceada::leerLinea, como referencia.
 *
 * @return list<array{0: int, 1: int, 2: int}>
 */
function bloquesDeReferencia(string $contenido): array
{
    $stream = fopen('php://memory', 'w+b');
    fwrite($stream, $contenido);
    rewind($stream);

    $bloques = [];
    $total = 0;
    $offset = 0;

    while (($linea = ImportarArchivoPoceada::leerLinea($stream)) !== null) {
        if ($total % ImportarArchivoPoceada::LINEAS_POR_BLOQUE === 0) {
            $bloques[] = [$offset, $total + 1, 0];
        }

        $bloques[count($bloques) - 1][2]++;
        $total++;
        $offset += $linea[1];
    }

    fclose($stream);

    return $bloques;
}

/**
 * Archivo subido comprimido con gzip, con el nombre del original, como lo envía el navegador.
 */
function archivoComprimido(string $contenido, string $nombre = 'AQP.txt'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, gzencode($contenido));
}

it('locates the blocks like a line by line reading, compressed or not', function (Closure $contenido, bool $comprimido) {
    Queue::fake();
    $contenido = $contenido();
    $archivo = $comprimido ? archivoComprimido($contenido) : UploadedFile::fake()->createWithContent('AQP.txt', $contenido);

    $import = ImportarArchivoPoceada::execute($archivo, sorteoPoceada());

    $bloques = bloquesDeReferencia($contenido);
    expect(Queue::pushed(ProcesarBloquePoceada::class)->map(fn (ProcesarBloquePoceada $bloque): array => [
        $bloque->offset, $bloque->primeraLinea, $bloque->lineas,
    ])->values()->all())->toBe($bloques)
        ->and($import->total_rows)->toBe(array_sum(array_column($bloques, 2)))
        ->and($import->file_size)->toBe(strlen($contenido))
        ->and($import->sha256)->toBe(hash('sha256', $contenido))
        ->and(Storage::disk('local')->get($import->archivo))->toBe($contenido);
})->with([
    'exactamente 10.000 líneas' => fn (): string => str_repeat("x\n", 10000),
    '10.000 líneas y una sin fin de línea' => fn (): string => str_repeat("x\n", 10000).'y',
    'líneas de largos distintos, vacías incluidas' => fn (): string => implode("\n", array_map(fn (int $i): string => str_repeat('a', $i % 50), range(1, 25000))),
    'CRLF y una línea vacía al final' => fn (): string => str_repeat("abc\r\n", 20000)."\r\n",
    'solo retorno de carro' => fn (): string => str_repeat("abc\r", 30000),
    'una línea más larga que lo que se lee de una vez' => fn (): string => str_repeat('z', 3_000_000)."\n".str_repeat("x\n", 10000),
    'un salto en el borde de una lectura' => fn (): string => str_repeat('a', (1 << 20) - 1)."\n".str_repeat("b\n", 19999).'c',
])->with(['sin comprimir' => false, 'comprimido' => true]);

it('accepts a file compressed by the browser and keeps the original', function () {
    $sorteo = sorteoPoceada();
    $contenido = implode("\r\n", lineasConTicketsCorrelativos(1, 3))."\r\n";

    $import = ImportarArchivoPoceada::execute(archivoComprimido($contenido), $sorteo);

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->file_name)->toBe('AQP.txt')
        ->and($import->file_size)->toBe(strlen($contenido))
        ->and($import->sha256)->toBe(hash('sha256', $contenido))
        ->and($import->archivo)->toBe("poceada/{$sorteo->id}/{$import->sha256}.txt")
        ->and($import->imported_rows)->toBe(3)
        ->and(Storage::disk('local')->get($import->archivo))->toBe($contenido);
});

it('treats the same file as already loaded whether it came compressed or not', function () {
    $sorteo = sorteoPoceada();
    $contenido = implode("\r\n", lineasConTicketsCorrelativos(1, 2))."\r\n";
    ImportarArchivoPoceada::execute(UploadedFile::fake()->createWithContent('AQP.txt', $contenido), $sorteo);
    ImportLog::query()->update(['status' => ImportStatus::Completada]);

    expect(rechazoDeCargaPoceada(archivoComprimido($contenido), $sorteo)['file'][0])->toStartWith('Este archivo ya está cargado');
});

it('rejects a compressed file that is damaged, cut or has more than one part', function (Closure $comprimido) {
    $contenido = implode("\r\n", lineasConTicketsCorrelativos(1, 200))."\r\n";
    $sorteo = sorteoPoceada();

    expect(rechazoDeCargaPoceada(UploadedFile::fake()->createWithContent('AQP.txt', $comprimido($contenido)), $sorteo))
        ->toBe(['file' => [ImportarArchivoPoceada::COMPRIMIDO_DANADO]])
        ->and(ImportLog::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'dañado' => function (string $contenido): string {
        $gz = gzencode($contenido);
        $gz[intdiv(strlen($gz), 2)] = chr(ord($gz[intdiv(strlen($gz), 2)]) ^ 0xFF);

        return $gz;
    },
    'cortado' => fn (string $contenido): string => substr(gzencode($contenido), 0, -20),
    'sin el final' => fn (string $contenido): string => substr(gzencode($contenido), 0, -4),
    'dos partes' => fn (string $contenido): string => gzencode($contenido).gzencode($contenido),
]);

it('rejects a compressed file that exceeds 300 MB once decompressed', function () {
    $ruta = tempnam(sys_get_temp_dir(), 'poceada');
    $salida = fopen($ruta, 'wb');
    $compresor = deflate_init(ZLIB_ENCODING_GZIP);
    $megabyte = str_repeat("0\n", 1 << 19);

    for ($i = 0; $i < 301; $i++) {
        fwrite($salida, deflate_add($compresor, $megabyte, ZLIB_NO_FLUSH));
    }

    fwrite($salida, deflate_add($compresor, '', ZLIB_FINISH));
    fclose($salida);

    try {
        $errores = rechazoDeCargaPoceada(new UploadedFile($ruta, 'AQP.txt', null, null, true), sorteoPoceada());
    } finally {
        @unlink($ruta);
    }

    expect($errores)->toBe(['file' => ['El archivo no debe superar los 300 MB.']])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('leaves no temporary file when an upload is rejected', function () {
    $sorteo = sorteoPoceada();
    $archivo = archivoPoceada(lineasConTicketsCorrelativos(1, 2));
    $import = ImportarArchivoPoceada::execute($archivo, $sorteo);

    expect(rechazoDeCargaPoceada(archivoPoceada(lineasConTicketsCorrelativos(3, 4)), $sorteo))->not->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([$import->refresh()->archivo]);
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

it('sets apart a ticket already loaded at the start of a full block', function (int $posicion) {
    $sorteo = sorteoPoceada();
    $anterior = cargaPoceada($sorteo, ['2026-12-20' => [str_pad((string) $posicion, 18, '0', STR_PAD_LEFT)]]);

    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 10000)), $sorteo);

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->imported_rows)->toBe(9999)
        ->and($import->resumen['repetidos'])->toBe(1)
        ->and($import->resumen['ya_cargados_en'])->toBe([$anterior->id => 1])
        ->and($import->error_log)->toBe([['line' => $posicion, 'error' => 'Ticket repetido: ya está cargado en este sorteo.']])
        ->and($import->tickets()->count())->toBe(9999);
})->with(['primera línea' => 1, 'mitad' => 5000, 'última línea' => 10000]);

it('does not hide an error other than a repeated ticket', function () {
    Queue::fake();
    $import = ImportarArchivoPoceada::execute(archivoPoceada(lineasConTicketsCorrelativos(1, 3)), sorteoPoceada());
    DB::statement('alter table tickets_poceada rename column terminal to terminal_anterior');

    expect(fn () => Queue::pushed(ProcesarBloquePoceada::class)->first()->handle())->toThrow(PDOException::class)
        ->and($import->refresh()->status)->toBe(ImportStatus::Procesando)
        ->and($import->processed_chunks)->toBe([]);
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
    $insercion = $consultas->search(fn (string $consulta): bool => str_starts_with($consulta, 'insert into "tickets_poceada"') || str_starts_with($consulta, 'copy tickets_poceada'));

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
