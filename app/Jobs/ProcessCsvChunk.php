<?php

namespace App\Jobs;

use App\Actions\Participantes\Transformers\CsvParticipanteTransformer;
use App\Actions\Participantes\Validators\ParticipanteRowValidator;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use App\Models\Sorteo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ProcessCsvChunk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Create a new job instance.
     *
     * @param  array<int, array<string, string|int|null>>  $chunk
     */
    public function __construct(
        public array $chunk,
        public int $sorteoId,
        public int $importLogId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (! Sorteo::query()->whereKey($this->sorteoId)->exists()) {
            throw new RuntimeException("El sorteo ya no existe (ID {$this->sorteoId}). Se canceló la importación.");
        }

        ['batch' => $batch, 'discarded' => $discarded, 'debugEntries' => $debugEntries] = $this->prepareBatch();

        // Las filas y sus contadores se guardan juntos: si el bloque se reintenta, no se cuenta dos veces.
        DB::transaction(function () use ($batch, $discarded, $debugEntries): void {
            // El lock evita que dos workers calculen contadores del mismo import a la vez.
            $log = ImportLog::query()->lockForUpdate()->find($this->importLogId);

            if ($log?->status !== ImportStatus::Procesando) {
                return;
            }

            $insertedCount = $this->storeBatch($batch);

            $log->imported_rows += $insertedCount;
            $log->skipped_rows += $discarded + max(count($batch) - $insertedCount, 0);

            if (! empty($debugEntries)) {
                $log->error_log = array_merge($log->error_log ?? [], $debugEntries);
            }

            if ($log->imported_rows + $log->skipped_rows >= $log->total_rows) {
                $log->status = ImportStatus::Completada;
            }

            $log->save();
        });
    }

    /**
     * Handle a job failure.
     */
    public function failed(?Throwable $exception): void
    {
        ImportLog::query()->find($this->importLogId)?->markAsFailed(
            $exception?->getMessage() ?? 'Error desconocido al procesar el bloque.'
        );
    }

    /**
     * @return array{batch: array<int, array<string, mixed>>, discarded: int, debugEntries: array<int, array<string, mixed>>}
     */
    private function prepareBatch(): array
    {
        $batch = [];
        $discarded = 0;
        $now = now();
        $debugEntries = [];
        $firstSeenByKey = [];

        foreach ($this->chunk as $row) {
            try {
                // Transform row using the existing Transformer logic which handles sanitization and mapping
                $mapped = CsvParticipanteTransformer::execute($row, $this->sorteoId);

                $validation = ParticipanteRowValidator::execute($mapped);

                if (! $validation['valid']) {
                    $discarded++;
                    $debugEntries[] = [
                        'type' => 'validation',
                        'line' => (int) ($row['_source_line'] ?? 0),
                        'error' => implode(' | ', $validation['errors']),
                    ];

                    continue;
                }

                $mapped['created_at'] = $now;
                $mapped['updated_at'] = $now;
                $compositeKey = implode('|', [
                    (string) $mapped['sorteo_id'],
                    (string) $mapped['dni'],
                    (string) $mapped['carton_number'],
                ]);

                if (isset($firstSeenByKey[$compositeKey])) {
                    $discarded++;
                    $debugEntries[] = [
                        'type' => 'duplicate',
                        'line' => (int) ($row['_source_line'] ?? 0),
                        'original_line' => (int) $firstSeenByKey[$compositeKey]['line'],
                        'error' => 'Registro duplicado dentro del mismo bloque.',
                        'match' => [
                            'sorteo_id' => $mapped['sorteo_id'],
                            'dni' => $mapped['dni'],
                            'carton_number' => $mapped['carton_number'],
                        ],
                    ];

                    continue;
                }

                $firstSeenByKey[$compositeKey] = [
                    'line' => (int) ($row['_source_line'] ?? 0),
                ];
                $batch[] = $mapped;
            } catch (Throwable $e) {
                $discarded++;
                $debugEntries[] = [
                    'type' => 'exception',
                    'line' => (int) ($row['_source_line'] ?? 0),
                    'error' => $e->getMessage(),
                ];
            }
        }

        return ['batch' => $batch, 'discarded' => $discarded, 'debugEntries' => $debugEntries];
    }

    /**
     * Upsert: inserta nuevos registros O actualiza import_log_id en los existentes.
     * Esto marca todos los registros presentes en este CSV como "vistos en este import",
     * permitiendo excluir participantes de imports anteriores que ya no están en el padrón.
     *
     * @param  array<int, array<string, mixed>>  $batch
     * @return int Cantidad de registros nuevos
     */
    private function storeBatch(array $batch): int
    {
        if (empty($batch)) {
            return 0;
        }

        $inscriptos = DB::table('inscriptos')->where('sorteo_id', $this->sorteoId);
        $countBefore = $inscriptos->count();

        DB::table('inscriptos')->upsert(
            array_map(fn (array $row): array => array_merge($row, ['import_log_id' => $this->importLogId]), $batch),
            ['sorteo_id', 'dni', 'carton_number'],
            ['import_log_id', 'updated_at']
        );

        return $inscriptos->count() - $countBefore;
    }
}
