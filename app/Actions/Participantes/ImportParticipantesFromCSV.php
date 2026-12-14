<?php

namespace App\Actions\Participantes;

use App\Actions\Action;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\ImportStatus;
use App\Jobs\ProcessCsvChunk;
use App\Models\ImportLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ImportParticipantesFromCSV
 *
 * Streams a CSV file and queues its rows in chunks for ProcessCsvChunk.
 *
 * Antes de leer el archivo guarda su SHA-256 en la importación, para poder identificar después el CSV
 * con que se cargó el padrón. Se rechaza mientras hay un sorteo en curso en el sorteo.
 */
abstract class ImportParticipantesFromCSV extends Action
{
    /** @var int */
    private const CHUNK_SIZE = 1000;

    /**
     * @return array{status:string,imported:int,failed:int,processed:int,chunks:int,errors:array<int,array<string,mixed>>}
     *
     * @throws ValidationException Si hay un sorteo en curso en el sorteo.
     */
    public static function execute(UploadedFile $file, int $sorteoId): array
    {
        ExigirSinSorteoEnCurso::execute($sorteoId);

        $path = $file->getRealPath();
        $fileName = $file->getClientOriginalName();
        $fileSize = $file->getSize();

        if ($path === false) {
            return [
                'status' => 'error',
                'imported' => 0,
                'failed' => 0,
                'processed' => 0,
                'chunks' => 0,
                'errors' => [
                    ['line' => 0, 'error' => 'No se pudo acceder al archivo subido.'],
                ],
            ];
        }

        $sha256 = hash_file('sha256', $path);
        $handle = $sha256 === false ? false : fopen($path, 'rb');
        if ($handle === false) {
            return [
                'status' => 'error',
                'imported' => 0,
                'failed' => 0,
                'processed' => 0,
                'chunks' => 0,
                'errors' => [
                    ['line' => 0, 'error' => 'No se pudo abrir el archivo CSV.'],
                ],
            ];
        }

        $imported = 0;
        $failed = 0;
        $processed = 0;
        $chunks = 0;
        $errors = [];

        $headers = [];
        $batch = [];

        // Un import nuevo reemplaza a los que quedaron sin terminar: sus bloques pendientes ya no se procesan.
        ImportLog::where('sorteo_id', $sorteoId)
            ->where('status', ImportStatus::Procesando)
            ->get()
            ->each(fn (ImportLog $unfinished) => $unfinished->markAsFailed('Reemplazada por una importación más nueva.'));

        // Create initial log entry
        $importLog = ImportLog::create([
            'sorteo_id' => $sorteoId,
            'status' => ImportStatus::Procesando,
            'file_name' => @mb_convert_encoding($fileName, 'UTF-8', 'UTF-8, ISO-8859-1'),
            'file_size' => $fileSize,
            'total_rows' => 0, // Will be updated
            'imported_rows' => 0,
            'skipped_rows' => 0,
            'error_log' => [],
            'user_id' => Auth::id(),
            'sha256' => $sha256,
        ]);

        try {
            // Detect delimiter from header line
            $headerLine = fgets($handle);
            if ($headerLine === false) {
                throw new \RuntimeException('El archivo CSV está vacío o es ilegible.');
            }
            // Strip UTF-8 BOM if present
            if (strncmp($headerLine, "\xEF\xBB\xBF", 3) === 0) {
                $headerLine = substr($headerLine, 3);
            }
            $semicolonCount = substr_count($headerLine, ';');
            $commaCount = substr_count($headerLine, ',');
            $delimiter = $semicolonCount > $commaCount ? ';' : ',';

            $rawHeaders = str_getcsv(rtrim($headerLine, "\r\n"), $delimiter, '"', '\\');
            $headers = array_map(function ($h) {
                $h = is_string($h) ? trim($h) : '';
                // Ensure UTF-8
                $h = @mb_convert_encoding($h, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                $hNorm = mb_strtolower($h, 'UTF-8');
                // normalize special headers
                $hNorm = str_replace(
                    [' ', '.', 'ó', 'á', 'é', 'í', 'ú', 'ñ'],
                    ['_', '', 'o', 'a', 'e', 'i', 'u', 'n'],
                    $hNorm
                );

                return $hNorm;
            }, $rawHeaders);
            Log::info('CSV import headers detected', ['headers' => $headers, 'delimiter' => $delimiter]);

            $totalRows = self::countRows($handle, $delimiter);
            if ($totalRows === 0) {
                throw new \RuntimeException('El archivo CSV no contiene registros.');
            }
            $importLog->update(['total_rows' => $totalRows]);

            $lineNumber = 1;
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $lineNumber++;

                $processed++;
                $assoc = [];
                foreach ($headers as $idx => $header) {
                    $value = isset($row[$idx]) ? (string) $row[$idx] : null;
                    // Ensure value is UTF-8
                    if ($value !== null) {
                        $value = @mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                    }
                    $assoc[$header] = $value;
                }
                $assoc['_source_line'] = $lineNumber;

                // Raw data is passed to the job, which handles validation/mapping
                $batch[] = $assoc;
                $imported++;

                if (count($batch) >= self::CHUNK_SIZE) {
                    ProcessCsvChunk::dispatch($batch, $sorteoId, $importLog->id, ++$chunks);
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                ProcessCsvChunk::dispatch($batch, $sorteoId, $importLog->id, ++$chunks);
            }
        } catch (\Throwable $e) {
            // Ensure error message is UTF-8 encoded
            $errorMessage = @mb_convert_encoding($e->getMessage(), 'UTF-8', 'UTF-8, ISO-8859-1');
            Log::error('CSV import failure', [
                'message' => $errorMessage,
            ]);
            $errors[] = ['line' => $processed + 1, 'error' => $errorMessage];
            $importLog->refresh()->markAsFailed($errorMessage);
        } finally {
            fclose($handle);
        }

        return [
            'status' => empty($errors) ? 'ok' : 'error',
            'imported' => 0, // Processing in background
            'failed' => 0,   // Processing in background
            'processed' => $processed,
            'chunks' => $chunks,
            'errors' => $errors,
        ];
    }

    /**
     * Cuenta las filas restantes y devuelve el puntero a su posición original.
     *
     * @param  resource  $handle
     */
    private static function countRows($handle, string $delimiter): int
    {
        $position = ftell($handle);
        $rows = 0;

        while (fgetcsv($handle, 0, $delimiter, '"', '\\') !== false) {
            $rows++;
        }

        fseek($handle, $position);

        return $rows;
    }
}
