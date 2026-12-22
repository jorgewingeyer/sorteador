<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\ImportStatus;
use App\Http\Requests\Poceada\ImportarArchivoRequest;
use App\Jobs\ProcesarBloquePoceada;
use App\Jobs\SincronizarAgenciasAlCargar;
use App\Models\ImportLog;
use App\Models\Sorteo;
use ErrorException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InflateContext;
use RuntimeException;

/**
 * ImportarArchivoPoceada
 *
 * Recibe el archivo de apuestas de la Poceada de un sorteo, lo guarda sin modificar y despacha un
 * ProcesarBloquePoceada por cada bloque de líneas, después de un SincronizarAgenciasAlCargar que actualiza
 * el catálogo de agencias. La carga queda en proceso hasta que se procesan todos sus bloques y después
 * espera la confirmación del operador.
 *
 * El navegador puede enviarlo comprimido con gzip: se guarda descomprimido, así que el archivo
 * guardado, su SHA-256 y su tamaño son los del original. Se recorre una sola vez: mientras se copia
 * al almacenamiento se calcula el SHA-256 y se ubican los bloques.
 */
abstract class ImportarArchivoPoceada extends Action
{
    public const LINEAS_POR_BLOQUE = 10000;

    public const COMPRIMIDO_DANADO = 'El archivo comprimido está dañado o incompleto: vuelve a subirlo.';

    /** Bytes que se piden al archivo por lectura mientras se recorre una línea. */
    private const BYTES_POR_LECTURA = 8192;

    /** Bytes que se leen de una vez al recibir un archivo sin comprimir. */
    private const BYTES_POR_TRAMO = 1 << 20;

    /** Bytes comprimidos que se descomprimen de una vez: acotan lo que ocupa en memoria cada tramo descomprimido. */
    private const BYTES_COMPRIMIDOS_POR_TRAMO = 1 << 14;

    private const CABECERA_GZIP = "\x1f\x8b";

    /**
     * @var array{tickets: int, anulados: int, reimpresos: int, vacias: int, errores: int, repetidos: int, errores_por_motivo: array<string, int>, por_fecha: array<string, int>}
     */
    public const RESUMEN_INICIAL = [
        'tickets' => 0,
        'anulados' => 0,
        'reimpresos' => 0,
        'vacias' => 0,
        'errores' => 0,
        'repetidos' => 0,
        'errores_por_motivo' => [],
        'por_fecha' => [],
        'ya_cargados_en' => [],
    ];

    /**
     * @throws ValidationException
     */
    public static function execute(UploadedFile $archivo, Sorteo $sorteo): ImportLog
    {
        $disco = Storage::disk('local');
        $carpeta = "poceada/{$sorteo->id}";
        $temporal = "{$carpeta}/.recibiendo-".Str::uuid()->toString();

        if (! $disco->makeDirectory($carpeta)) {
            throw new RuntimeException('No se pudo preparar la carpeta del archivo subido.');
        }

        try {
            ['sha256' => $sha256, 'bytes' => $bytes, 'lineas' => $totalLineas, 'bloques' => $bloques] = self::recibir((string) $archivo->getRealPath(), $disco->path($temporal));

            return DB::transaction(function () use ($archivo, $sorteo, $disco, $carpeta, $temporal, $sha256, $bytes, $totalLineas, $bloques): ImportLog {
                $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($sorteo->id);

                ExigirSinSorteoEnCurso::execute($sorteo->id);

                self::verificarQueSePuedeCargar($sorteo, $sha256, $totalLineas);

                $guardado = "{$carpeta}/{$sha256}.txt";

                if (! $disco->move($temporal, $guardado)) {
                    throw new RuntimeException('No se pudo guardar el archivo subido.');
                }

                return self::crearCarga($archivo, $sorteo, $guardado, $sha256, $bytes, $totalLineas, $bloques);
            });
        } finally {
            $disco->delete($temporal);
        }
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int}>  $bloques
     */
    private static function crearCarga(UploadedFile $archivo, Sorteo $sorteo, string $guardado, string $sha256, int $bytes, int $totalLineas, array $bloques): ImportLog
    {
        $import = ImportLog::create([
            'sorteo_id' => $sorteo->id,
            'status' => ImportStatus::Procesando,
            'file_name' => mb_convert_encoding($archivo->getClientOriginalName(), 'UTF-8', 'UTF-8, ISO-8859-1'),
            'file_size' => $bytes,
            'total_rows' => $totalLineas,
            'imported_rows' => 0,
            'skipped_rows' => 0,
            'processed_chunks' => [],
            'error_log' => [],
            'user_id' => Auth::id(),
            'sha256' => $sha256,
            'archivo' => $guardado,
            'resumen' => self::RESUMEN_INICIAL,
        ]);

        // Antes que los bloques: sus tickets toman la localidad del catálogo de agencias recién traído
        SincronizarAgenciasAlCargar::dispatch()->afterCommit();

        foreach ($bloques as $indice => [$offset, $primeraLinea, $lineas]) {
            ProcesarBloquePoceada::dispatch($import->id, $indice + 1, $offset, $primeraLinea, $lineas)->afterCommit();
        }

        return $import;
    }

    /**
     * Rechaza la carga si el sorteo no es de Poceada, si su final ya tiene ganadores (sus tickets no se
     * podrían confirmar), si hay otra carga sin terminar, si el mismo archivo ya está cargado (salvo que
     * esa carga se haya descartado o haya fallado) o si está vacío.
     *
     * @throws ValidationException
     */
    private static function verificarQueSePuedeCargar(Sorteo $sorteo, string $sha256, int $totalLineas): void
    {
        if (! $sorteo->esPoceada()) {
            throw self::rechazo('Este sorteo no es de modalidad Estímulo Poceada.');
        }

        if (ConfirmarImportacionPoceada::finalConGanadores($sorteo->id)) {
            throw self::rechazo(ConfirmarImportacionPoceada::FINAL_CON_GANADORES);
        }

        $hayOtraSinTerminar = $sorteo->importaciones()
            ->whereIn('status', [ImportStatus::Procesando, ImportStatus::PorConfirmar])
            ->exists();

        if ($hayOtraSinTerminar) {
            throw self::rechazo('Hay otro archivo en proceso o sin confirmar. Confírmalo o descártalo antes de cargar otro.');
        }

        $mismoArchivo = $sorteo->importaciones()
            ->where('sha256', $sha256)
            ->whereNotIn('status', [ImportStatus::Descartada, ImportStatus::Fallida])
            ->latest('id')
            ->first();

        if ($mismoArchivo !== null) {
            throw self::rechazo("Este archivo ya está cargado (carga del {$mismoArchivo->created_at->format('d/m/Y H:i')}).");
        }

        if ($totalLineas === 0) {
            throw self::rechazo('El archivo está vacío.');
        }
    }

    /**
     * Una pasada por el archivo subido: lo copia (descomprimido, si llegó con gzip) a la ruta dada,
     * calcula su SHA-256 y anota dónde empieza cada bloque. Una línea termina en \n o en el fin del
     * archivo, igual que en leerLinea.
     *
     * @return array{sha256: string, bytes: int, lineas: int, bloques: list<array{0: int, 1: int, 2: int}>} bloques: [offset, primera_linea, lineas] de cada uno
     *
     * @throws ValidationException
     */
    private static function recibir(string $origen, string $destino): array
    {
        $entrada = is_file($origen) ? fopen($origen, 'rb') : false;

        if ($entrada === false) {
            throw self::rechazo('No se pudo leer el archivo subido.');
        }

        $salida = fopen($destino, 'xb');

        if ($salida === false) {
            fclose($entrada);

            throw new RuntimeException('No se pudo guardar el archivo subido.');
        }

        try {
            $comprimido = fread($entrada, 2) === self::CABECERA_GZIP;
            rewind($entrada);

            $inflador = $comprimido ? inflate_init(ZLIB_ENCODING_GZIP) : null;
            $hash = hash_init('sha256');
            $maximoDeBytes = ImportarArchivoRequest::MAX_UPLOAD_KB * 1024;
            $bytes = 0;
            $saltos = 0;
            $proximoInicio = self::LINEAS_POR_BLOQUE;
            $inicios = [0];
            $terminaEnSalto = true;

            while (($leido = fread($entrada, $comprimido ? self::BYTES_COMPRIMIDOS_POR_TRAMO : self::BYTES_POR_TRAMO)) !== false && $leido !== '') {
                $datos = $inflador === null ? $leido : self::descomprimir($inflador, $leido);

                if ($datos === '') {
                    continue;
                }

                $bytes += strlen($datos);

                if ($bytes > $maximoDeBytes) {
                    throw self::rechazo('El archivo no debe superar los '.intdiv(ImportarArchivoRequest::MAX_UPLOAD_KB, 1024).' MB.');
                }

                hash_update($hash, $datos);

                if (fwrite($salida, $datos) !== strlen($datos)) {
                    throw new RuntimeException('No se pudo guardar el archivo subido.');
                }

                $saltosDelTramo = substr_count($datos, "\n");

                if ($saltos + $saltosDelTramo < $proximoInicio) {
                    $saltos += $saltosDelTramo;
                } else {
                    $desde = $bytes - strlen($datos);
                    $posicion = -1;

                    while (($posicion = strpos($datos, "\n", $posicion + 1)) !== false) {
                        if (++$saltos === $proximoInicio) {
                            $inicios[] = $desde + $posicion + 1;
                            $proximoInicio += self::LINEAS_POR_BLOQUE;
                        }
                    }
                }

                $terminaEnSalto = str_ends_with($datos, "\n");
            }

            if (! feof($entrada)) {
                throw self::rechazo('No se pudo leer el archivo subido.');
            }

            if ($inflador !== null && inflate_get_status($inflador) !== ZLIB_STREAM_END) {
                throw self::rechazo(self::COMPRIMIDO_DANADO);
            }

            if (! fflush($salida)) {
                throw new RuntimeException('No se pudo guardar el archivo subido.');
            }
        } finally {
            fclose($entrada);
            fclose($salida);
        }

        $totalLineas = $saltos + ($terminaEnSalto ? 0 : 1);
        $bloques = [];

        foreach ($inicios as $indice => $offset) {
            $anteriores = $indice * self::LINEAS_POR_BLOQUE;

            if ($anteriores < $totalLineas) {
                $bloques[] = [$offset, $anteriores + 1, min(self::LINEAS_POR_BLOQUE, $totalLineas - $anteriores)];
            }
        }

        return ['sha256' => hash_final($hash), 'bytes' => $bytes, 'lineas' => $totalLineas, 'bloques' => $bloques];
    }

    /**
     * Descomprime un tramo. Rechaza datos dañados y lo que siga al final del contenido comprimido (otro
     * archivo pegado a continuación): no se descarta nada en silencio.
     *
     * @throws ValidationException
     */
    private static function descomprimir(InflateContext $inflador, string $tramo): string
    {
        if (inflate_get_status($inflador) === ZLIB_STREAM_END) {
            throw self::rechazo(self::COMPRIMIDO_DANADO);
        }

        $leidoAntes = inflate_get_read_len($inflador);

        try {
            $datos = inflate_add($inflador, $tramo, ZLIB_SYNC_FLUSH);
        } catch (ErrorException) {
            $datos = false;
        }

        if ($datos === false) {
            throw self::rechazo(self::COMPRIMIDO_DANADO);
        }

        if (inflate_get_status($inflador) === ZLIB_STREAM_END && inflate_get_read_len($inflador) - $leidoAntes < strlen($tramo)) {
            throw self::rechazo(self::COMPRIMIDO_DANADO);
        }

        return $datos;
    }

    /**
     * Lee la línea siguiente, hasta el \n incluido, sin guardar en memoria más que su comienzo: los
     * primeros LeerLineaPoceada::BYTES_MAXIMOS_POR_LINEA + 1 bytes, que alcanzan para clasificarla (una
     * línea más larga es un error de longitud o de fin de línea). Así un archivo sin \n, como uno con fin
     * de línea solo \r, se recorre sin cargarlo entero.
     *
     * @param  resource  $stream
     * @return array{0: string, 1: int}|null El comienzo de la línea y cuántos bytes ocupa entera, o null al final del archivo
     */
    public static function leerLinea($stream): ?array
    {
        $maximo = LeerLineaPoceada::BYTES_MAXIMOS_POR_LINEA + 1;
        $comienzo = '';
        $bytes = 0;

        while (($trozo = fgets($stream, self::BYTES_POR_LECTURA + 1)) !== false) {
            $bytes += strlen($trozo);

            if (strlen($comienzo) < $maximo) {
                $comienzo .= substr($trozo, 0, $maximo - strlen($comienzo));
            }

            if (str_ends_with($trozo, "\n")) {
                break;
            }
        }

        return $bytes === 0 ? null : [$comienzo, $bytes];
    }

    private static function rechazo(string $mensaje): ValidationException
    {
        return ValidationException::withMessages(['file' => $mensaje]);
    }
}
