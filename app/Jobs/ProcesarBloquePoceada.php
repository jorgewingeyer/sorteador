<?php

namespace App\Jobs;

use App\Actions\Agencias\SincronizarAgencias;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Poceada\LeerLineaPoceada;
use App\Enums\ImportStatus;
use App\Exceptions\ArchivoDeCargaIlegible;
use App\Models\Agencia;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Pdo\Pgsql;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * ProcesarBloquePoceada
 *
 * Procesa un bloque de líneas del archivo guardado de una carga de Poceada: guarda sus tickets y
 * suma sus contadores. Un bloque entregado dos veces, o que llega a una carga que ya no está en
 * proceso, no hace nada. El último bloque deja la carga esperando confirmación.
 *
 * Bloquea primero el sorteo y después la carga, en el mismo orden que la subida y el descarte,
 * para evitar un interbloqueo con ellos.
 *
 * Cada ticket toma la localidad de su punto de venta (agencia y subagencia) del catálogo de agencias; si no
 * figura, queda sin localidad. Al terminar la carga se completan desde el catálogo los que hayan quedado sin
 * ella, por si el catálogo se actualizó mientras se procesaban los bloques.
 *
 * Los tickets se guardan de una vez y solo si el intento falla, porque alguno ya está cargado en el
 * sorteo (el índice único de sorteo y número de ticket lo rechaza), se buscan los repetidos uno por
 * uno: casi nunca los hay. En PostgreSQL se guardan con COPY, que es varias veces más rápido que INSERT.
 */
class ProcesarBloquePoceada implements ShouldQueue
{
    use Queueable;

    public const MAXIMO_DETALLES_DE_ERROR = 500;

    /** Lo que ve el operador cuando una carga falla por una causa que no es del archivo (el detalle queda en failed_jobs). */
    public const CARGA_FALLIDA = 'No se pudo terminar de procesar el archivo. Vuelve a subirlo; si se repite, avisa al administrador.';

    private const TICKETS_POR_TANDA = 1000;

    private const CODIGO_REPETIDO = 'repetido';

    public int $tries = 3;

    /**
     * Segundos de espera antes del segundo y del tercer intento.
     *
     * @var array<int, int>
     */
    public array $backoff = [5, 30];

    public function __construct(
        public int $importLogId,
        public int $numero,
        public int $offset,
        public int $primeraLinea,
        public int $lineas,
    ) {}

    public function handle(): void
    {
        $import = ImportLog::query()->find($this->importLogId);

        if ($import?->status !== ImportStatus::Procesando) {
            return;
        }

        $bloque = $this->clasificar($this->leerLineas($import->archivo), $import, Agencia::localidades());
        $sorteoId = $import->sorteo_id;

        DB::transaction(function () use ($bloque, $sorteoId): void {
            Sorteo::query()->whereKey($sorteoId)->sharedLock()->first();
            $import = ImportLog::query()->lockForUpdate()->find($this->importLogId);

            if ($import?->status !== ImportStatus::Procesando) {
                return;
            }

            if (in_array($this->numero, $import->processed_chunks ?? [], true)) {
                return;
            }

            [$tickets, $yaCargados, $yaCargadosPorCarga] = $this->guardarTickets($import, $bloque['tickets']);

            $problemas = [...$bloque['problemas'], ...$yaCargados];
            usort($problemas, fn (array $a, array $b): int => $a['line'] <=> $b['line']);

            $this->sumarAlResumen($import, count($tickets), $bloque['anulados'], $bloque['vacias'], $problemas, $yaCargadosPorCarga);

            $import->processed_chunks = [...($import->processed_chunks ?? []), $this->numero];
            $import->imported_rows += count($tickets);
            $import->skipped_rows += $bloque['vacias'] + $bloque['anulados'] + count($problemas);
            $import->error_log = $this->agregarDetalles($import->error_log ?? [], $problemas);

            if ($import->imported_rows + $import->skipped_rows >= $import->total_rows) {
                $this->completar($import);
            }

            $import->save();
        });
    }

    /**
     * Marca la carga como fallida y borra los tickets que ya guardaron sus otros bloques, para que
     * el mismo archivo se pueda volver a cargar. No toca una carga que ya no está en proceso.
     *
     * El motivo que ve el operador es un texto fijo, salvo que el archivo mismo no se pudo leer. Como la
     * carga dejó de estar en proceso, se despachan las listas que la esperaban (sin eso quedarían
     * "preparándose" hasta la próxima confirmación o descarte).
     */
    public function failed(?Throwable $exception): void
    {
        $sorteoId = ImportLog::query()->whereKey($this->importLogId)->value('sorteo_id');

        if ($sorteoId === null) {
            return;
        }

        DB::transaction(function () use ($sorteoId, $exception): void {
            Sorteo::query()->whereKey($sorteoId)->lockForUpdate()->first();
            $import = ImportLog::query()->lockForUpdate()->find($this->importLogId);

            if ($import?->status !== ImportStatus::Procesando) {
                return;
            }

            $import->tickets()->delete();
            $import->markAsFailed($exception instanceof ArchivoDeCargaIlegible
                ? $exception->getMessage().' Vuelve a subirlo; si se repite, avisa al administrador.'
                : self::CARGA_FALLIDA);

            ConfirmarImportacionPoceada::despacharArmadoDeListas($sorteoId);
        });
    }

    /**
     * Lee las líneas del bloque desde el archivo guardado de la carga. De una línea demasiado larga
     * guarda solo el comienzo, que alcanza para marcarla como error.
     *
     * @return list<string>
     */
    private function leerLineas(?string $archivo): array
    {
        $stream = $archivo === null ? null : Storage::disk('local')->readStream($archivo);

        if (! is_resource($stream)) {
            throw new ArchivoDeCargaIlegible('No se pudo abrir el archivo de la carga.');
        }

        $lineas = [];

        try {
            if (fseek($stream, $this->offset) !== 0) {
                throw new ArchivoDeCargaIlegible('No se pudo ubicar el bloque '.$this->numero.' en el archivo de la carga.');
            }

            while (count($lineas) < $this->lineas && ($linea = ImportarArchivoPoceada::leerLinea($stream)) !== null) {
                $lineas[] = $linea[0];
            }
        } finally {
            fclose($stream);
        }

        if (count($lineas) !== $this->lineas) {
            throw new ArchivoDeCargaIlegible('El archivo de la carga terminó antes de lo esperado en el bloque '.$this->numero.'.');
        }

        return $lineas;
    }

    /**
     * Clasifica cada línea y aparta los tickets repetidos dentro del bloque. A cada ticket le agrega la localidad
     * de su punto de venta.
     *
     * @param  list<string>  $lineas
     * @param  array<int, array<int, string>>  $localidades  Localidad por agencia y subagencia (Agencia::localidades)
     * @return array{tickets: list<array<string, mixed>>, anulados: int, vacias: int, problemas: list<array{line: int, codigo: string, error: string}>}
     */
    private function clasificar(array $lineas, ImportLog $import, array $localidades): array
    {
        $tickets = [];
        $anulados = 0;
        $vacias = 0;
        $problemas = [];
        $lineaDeCadaTicket = [];
        $ahora = now();

        foreach ($lineas as $indice => $linea) {
            $numeroDeLinea = $this->primeraLinea + $indice;
            $leida = LeerLineaPoceada::execute($linea);

            if ($leida['tipo'] === 'vacia') {
                $vacias++;

                continue;
            }

            if ($leida['tipo'] === 'anulado') {
                $anulados++;

                continue;
            }

            if ($leida['tipo'] === 'error') {
                $problemas[] = ['line' => $numeroDeLinea, 'codigo' => $leida['codigo'], 'error' => $leida['motivo']];

                continue;
            }

            $idTicket = $leida['ticket']['id_ticket'];

            if (isset($lineaDeCadaTicket[$idTicket])) {
                $problemas[] = $this->repetido($numeroDeLinea, $lineaDeCadaTicket[$idTicket]);

                continue;
            }

            $lineaDeCadaTicket[$idTicket] = $numeroDeLinea;
            $tickets[] = [
                ...$leida['ticket'],
                'localidad' => $localidades[$leida['ticket']['agencia']][$leida['ticket']['subagencia']] ?? null,
                'sorteo_id' => $import->sorteo_id,
                'import_log_id' => $import->id,
                'linea' => $numeroDeLinea,
                'created_at' => $ahora,
            ];
        }

        return ['tickets' => $tickets, 'anulados' => $anulados, 'vacias' => $vacias, 'problemas' => $problemas];
    }

    /**
     * Guarda los tickets del bloque que no están cargados en el sorteo. Primero intenta guardarlos todos.
     * Si ese intento falla, casi siempre porque el índice único rechaza un ticket ya cargado, se deshace y
     * los tickets se guardan apartando antes los repetidos. No se mira el código del error: según la
     * versión de libpq, el de un COPY rechazado puede no ser el de clave repetida. Si la causa era otra,
     * el segundo intento la vuelve a encontrar y la informa.
     *
     * @param  list<array<string, mixed>>  $tickets
     * @return array{0: list<array<string, mixed>>, 1: list<array{line: int, codigo: string, error: string}>, 2: array<int, int>}
     */
    private function guardarTickets(ImportLog $import, array $tickets): array
    {
        try {
            DB::transaction(fn () => $this->insertar($tickets));

            return [$tickets, [], []];
        } catch (PDOException) {
            [$nuevos, $yaCargados, $porCarga] = $this->apartarYaCargados($import, $tickets);
            $this->insertar($nuevos);

            return [$nuevos, $yaCargados, $porCarga];
        }
    }

    /**
     * En PostgreSQL con COPY; en otra base, con INSERT por tandas.
     *
     * @param  list<array<string, mixed>>  $tickets
     */
    private function insertar(array $tickets): void
    {
        if ($tickets === []) {
            return;
        }

        $pdo = DB::connection()->getPdo();

        if (! $pdo instanceof Pgsql) {
            foreach (array_chunk($tickets, self::TICKETS_POR_TANDA) as $tanda) {
                TicketPoceada::query()->insert($tanda);
            }

            return;
        }

        $columnas = implode(', ', array_keys($tickets[0]));
        $filas = array_map(fn (array $ticket): string => implode("\t", array_map(self::valorParaCopy(...), $ticket)), $tickets);
        $inicio = microtime(true);

        // PDO arma NULL AS E'...': la barra del marcador \N va escapada
        if (! $pdo->copyFromArray('tickets_poceada', $filas, "\t", '\\\\N', $columnas)) {
            throw new RuntimeException('No se pudieron guardar los tickets del bloque '.$this->numero.'.');
        }

        DB::connection()->logQuery("copy tickets_poceada ({$columnas}) from stdin", [], round((microtime(true) - $inicio) * 1000, 2));
    }

    /**
     * Un valor en el formato de texto de COPY: null como \N y sin tabuladores, saltos ni barras sin escapar.
     */
    private static function valorParaCopy(mixed $valor): string
    {
        if ($valor === null) {
            return '\N';
        }

        $texto = $valor instanceof DateTimeInterface ? $valor->format('Y-m-d H:i:s') : (string) $valor;

        return strtr($texto, ['\\' => '\\\\', "\t" => '\t', "\n" => '\n', "\r" => '\r']);
    }

    /**
     * Aparta los tickets que ya están cargados en el sorteo. Debe correr con la carga bloqueada, para
     * ver los tickets que guardaron los otros bloques de la misma carga.
     *
     * Cuenta, por carga de origen, los tickets que ya estaban en otra carga: esa carga no se puede
     * descartar mientras esta siga vigente, porque se llevaría tickets que esta también trae
     * (DescartarImportacionPoceada).
     *
     * @param  list<array<string, mixed>>  $tickets
     * @return array{0: list<array<string, mixed>>, 1: list<array{line: int, codigo: string, error: string}>, 2: array<int, int>}
     */
    private function apartarYaCargados(ImportLog $import, array $tickets): array
    {
        $cargados = collect(array_chunk(array_column($tickets, 'id_ticket'), self::TICKETS_POR_TANDA))
            ->flatMap(fn (array $tanda) => TicketPoceada::query()
                ->where('sorteo_id', $import->sorteo_id)
                ->whereIn('id_ticket', $tanda)
                ->get(['id_ticket', 'import_log_id', 'linea']))
            ->keyBy('id_ticket');

        $nuevos = [];
        $yaCargados = [];
        $porCarga = [];

        foreach ($tickets as $ticket) {
            $cargado = $cargados->get($ticket['id_ticket']);

            if ($cargado === null) {
                $nuevos[] = $ticket;

                continue;
            }

            $origen = (int) $cargado->import_log_id;

            if ($origen === $import->id) {
                $yaCargados[] = $this->repetido($ticket['linea'], $cargado->linea);

                continue;
            }

            $porCarga[$origen] = ($porCarga[$origen] ?? 0) + 1;
            $yaCargados[] = ['line' => $ticket['linea'], 'codigo' => self::CODIGO_REPETIDO, 'error' => 'Ticket repetido: ya está cargado en este sorteo.'];
        }

        return [$nuevos, $yaCargados, $porCarga];
    }

    /**
     * @return array{line: int, codigo: string, error: string}
     */
    private function repetido(int $linea, int $primeraLinea): array
    {
        return ['line' => $linea, 'codigo' => self::CODIGO_REPETIDO, 'error' => "Ticket repetido: ya figura en la línea {$primeraLinea}."];
    }

    /**
     * Suma los contadores del bloque. Los repetidos se cuentan aparte de los errores de lectura;
     * errores_por_motivo los desglosa a todos por código.
     *
     * @param  list<array{line: int, codigo: string, error: string}>  $problemas
     * @param  array<int, int>  $yaCargadosPorCarga  Tickets que ya estaban en otra carga, por id de esa carga
     */
    private function sumarAlResumen(ImportLog $import, int $tickets, int $anulados, int $vacias, array $problemas, array $yaCargadosPorCarga): void
    {
        $resumen = array_replace(ImportarArchivoPoceada::RESUMEN_INICIAL, $import->resumen ?? []);
        $repetidos = count(array_filter($problemas, fn (array $problema): bool => $problema['codigo'] === self::CODIGO_REPETIDO));

        $resumen['tickets'] += $tickets;
        $resumen['anulados'] += $anulados;
        $resumen['vacias'] += $vacias;
        $resumen['repetidos'] += $repetidos;
        $resumen['errores'] += count($problemas) - $repetidos;

        foreach ($problemas as $problema) {
            $resumen['errores_por_motivo'][$problema['codigo']] = ($resumen['errores_por_motivo'][$problema['codigo']] ?? 0) + 1;
        }

        foreach ($yaCargadosPorCarga as $origen => $cantidad) {
            $resumen['ya_cargados_en'][$origen] = ($resumen['ya_cargados_en'][$origen] ?? 0) + $cantidad;
        }

        $import->resumen = $resumen;
    }

    /**
     * Agrega los detalles de los problemas del bloque sin pasar del máximo guardado por carga.
     *
     * @param  array<int, array<string, mixed>>  $errorLog
     * @param  list<array{line: int, codigo: string, error: string}>  $problemas
     * @return array<int, array<string, mixed>>
     */
    private function agregarDetalles(array $errorLog, array $problemas): array
    {
        $lugar = max(0, self::MAXIMO_DETALLES_DE_ERROR - count($errorLog));

        $detalles = array_map(
            fn (array $problema): array => ['line' => $problema['line'], 'error' => $problema['error']],
            array_slice($problemas, 0, $lugar),
        );

        return [...$errorLog, ...$detalles];
    }

    /**
     * Deja la carga esperando confirmación, con sus tickets por fecha de venta y sus reimpresos, y completa la
     * localidad de los tickets que quedaron sin ella.
     */
    private function completar(ImportLog $import): void
    {
        SincronizarAgencias::completarTickets($import->id);

        $resumen = $import->resumen;

        $resumen['por_fecha'] = $import->tickets()
            ->select('fecha_venta')
            ->selectRaw('count(*) as tickets')
            ->groupBy('fecha_venta')
            ->orderBy('fecha_venta')
            ->pluck('tickets', 'fecha_venta')
            ->map(fn (int|string $cantidad): int => (int) $cantidad)
            ->all();

        $resumen['reimpresos'] = $import->tickets()->where('estado', 'R')->count();

        $import->resumen = $resumen;
        $import->status = ImportStatus::PorConfirmar;
    }
}
