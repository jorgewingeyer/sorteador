<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\ImportStatus;
use App\Jobs\ProcesarBloquePoceada;
use App\Models\ImportLog;
use App\Models\Sorteo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * ImportarArchivoPoceada
 *
 * Recibe el archivo de apuestas de la Poceada de un sorteo, lo guarda sin modificar y despacha un
 * ProcesarBloquePoceada por cada bloque de líneas. La carga queda en proceso hasta que se procesan
 * todos sus bloques y después espera la confirmación del operador.
 */
abstract class ImportarArchivoPoceada extends Action
{
    public const LINEAS_POR_BLOQUE = 10000;

    /** Bytes que se piden al archivo por lectura mientras se recorre una línea. */
    private const BYTES_POR_LECTURA = 8192;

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
        $ruta = (string) $archivo->getRealPath();
        $sha256 = is_file($ruta) ? hash_file('sha256', $ruta) : false;

        if ($sha256 === false) {
            throw self::rechazo('No se pudo leer el archivo subido.');
        }

        [$totalLineas, $bloques] = self::ubicarBloques($ruta);

        return DB::transaction(function () use ($archivo, $sorteo, $sha256, $totalLineas, $bloques): ImportLog {
            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($sorteo->id);

            ExigirSinSorteoEnCurso::execute($sorteo->id);

            self::verificarQueSePuedeCargar($sorteo, $sha256, $totalLineas);

            $guardado = Storage::disk('local')->putFileAs("poceada/{$sorteo->id}", $archivo, "{$sha256}.txt");

            if ($guardado === false) {
                throw new RuntimeException('No se pudo guardar el archivo subido.');
            }

            $import = ImportLog::create([
                'sorteo_id' => $sorteo->id,
                'status' => ImportStatus::Procesando,
                'file_name' => mb_convert_encoding($archivo->getClientOriginalName(), 'UTF-8', 'UTF-8, ISO-8859-1'),
                'file_size' => (int) $archivo->getSize(),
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

            foreach ($bloques as $indice => [$offset, $primeraLinea, $lineas]) {
                ProcesarBloquePoceada::dispatch($import->id, $indice + 1, $offset, $primeraLinea, $lineas)->afterCommit();
            }

            return $import;
        });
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
     * Una pasada por el archivo: cuenta las líneas y anota dónde empieza cada bloque.
     *
     * @return array{0: int, 1: list<array{0: int, 1: int, 2: int}>} Total de líneas y [offset, primera_linea, lineas] de cada bloque
     */
    private static function ubicarBloques(string $ruta): array
    {
        $handle = fopen($ruta, 'rb');

        if ($handle === false) {
            throw self::rechazo('No se pudo leer el archivo subido.');
        }

        $bloques = [];
        $totalLineas = 0;
        $offset = 0;

        try {
            while (($linea = self::leerLinea($handle)) !== null) {
                if ($totalLineas % self::LINEAS_POR_BLOQUE === 0) {
                    $bloques[] = [$offset, $totalLineas + 1, 0];
                }

                $bloques[count($bloques) - 1][2]++;
                $totalLineas++;
                $offset += $linea[1];
            }
        } finally {
            fclose($handle);
        }

        return [$totalLineas, $bloques];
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
