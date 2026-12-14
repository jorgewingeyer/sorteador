<?php

namespace App\Actions\Sistema;

use App\Actions\Action;
use App\Actions\Verificacion\TicketsDeLosArchivosPoceada;
use App\Enums\ImportStatus;
use App\Enums\ModalidadSorteo;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * DepurarArchivosPoceada
 *
 * Borra del disco local los archivos .txt de las cargas de Poceada descartadas o fallidas. No borra filas de la
 * base: la carga queda registrada con su SHA-256.
 *
 * El archivo se guarda como poceada/{sorteo}/{sha256}.txt, así que el mismo contenido subido otra vez usa la
 * misma ruta. Una ruta se conserva si la usa otra carga que no está descartada ni fallida, si la cita alguna
 * auditoría (aunque esté anulada: el sorteo se sigue pudiendo verificar desde el archivo) o si es de una carga
 * descartada después de subirse otra (la regla de repetidos apartó tickets por ella y verificar esa otra carga
 * la necesita).
 *
 * Cada sorteo se depura con el sorteo bloqueado, como lo bloquea la subida antes de guardar el archivo: una
 * subida del mismo contenido espera o ya está registrada y conserva la ruta.
 */
abstract class DepurarArchivosPoceada extends Action
{
    private const CARPETA = 'poceada/';

    /**
     * @param  bool  $simular  Solo informa qué borraría
     * @return array{simulacion: bool, borrados: list<array{ruta: string, cargas: list<int>, bytes: int}>, conservados: list<array{ruta: string, cargas: list<int>, motivo: string}>, bytes_liberados: int}
     */
    public static function execute(bool $simular = false): array
    {
        $citadas = self::cargasCitadasPorAuditorias();
        $borrados = [];
        $conservados = [];

        $sorteoIds = ImportLog::query()
            ->whereNotNull('archivo')
            ->whereIn('status', [ImportStatus::Descartada, ImportStatus::Fallida])
            ->whereHas('sorteo', fn ($query) => $query->where('modalidad', ModalidadSorteo::Poceada))
            ->distinct()
            ->orderBy('sorteo_id')
            ->pluck('sorteo_id');

        foreach ($sorteoIds as $sorteoId) {
            DB::transaction(function () use ($sorteoId, $citadas, $simular, &$borrados, &$conservados): void {
                Sorteo::query()->lockForUpdate()->findOrFail($sorteoId);

                $cargas = ImportLog::query()
                    ->where('sorteo_id', $sorteoId)
                    ->orderBy('id')
                    ->get(['id', 'sorteo_id', 'status', 'archivo', 'created_at', 'descartada_en']);

                foreach ($cargas->whereNotNull('archivo')->groupBy('archivo') as $ruta => $mismaRuta) {
                    $ruta = (string) $ruta;

                    if (! $mismaRuta->contains(fn (ImportLog $carga): bool => self::descartadaOFallida($carga)) || ! Storage::disk('local')->exists($ruta)) {
                        continue;
                    }

                    $ids = $mismaRuta->pluck('id')->all();
                    $motivo = self::motivoParaConservar($ruta, $mismaRuta, $cargas, $citadas);

                    if ($motivo !== null) {
                        $conservados[] = ['ruta' => $ruta, 'cargas' => $ids, 'motivo' => $motivo];

                        continue;
                    }

                    $bytes = Storage::disk('local')->size($ruta);

                    if (! $simular && ! Storage::disk('local')->delete($ruta)) {
                        throw new RuntimeException("No se pudo borrar el archivo {$ruta}.");
                    }

                    $borrados[] = ['ruta' => $ruta, 'cargas' => $ids, 'bytes' => $bytes];
                }
            });
        }

        return [
            'simulacion' => $simular,
            'borrados' => $borrados,
            'conservados' => $conservados,
            'bytes_liberados' => array_sum(array_column($borrados, 'bytes')),
        ];
    }

    /**
     * Por qué no se borra la ruta, o null si se puede borrar.
     *
     * @param  Collection<int, ImportLog>  $mismaRuta  Las cargas del sorteo con esta ruta
     * @param  Collection<int, ImportLog>  $cargas  Todas las cargas del sorteo
     * @param  array<int, true>  $citadas
     */
    private static function motivoParaConservar(string $ruta, Collection $mismaRuta, Collection $cargas, array $citadas): ?string
    {
        if (! str_starts_with($ruta, self::CARPETA)) {
            return 'No está en la carpeta de archivos de la Poceada.';
        }

        $vigente = $mismaRuta->first(fn (ImportLog $carga): bool => ! self::descartadaOFallida($carga));

        if ($vigente !== null) {
            return "Lo usa la carga {$vigente->id}, que está {$vigente->status->value}.";
        }

        $citada = $mismaRuta->first(fn (ImportLog $carga): bool => isset($citadas[$carga->id]));

        if ($citada !== null) {
            return "Una auditoría cita la carga {$citada->id}: se necesita para verificar ese sorteo.";
        }

        $influyente = $mismaRuta->first(fn (ImportLog $carga): bool => TicketsDeLosArchivosPoceada::influyeEnOtrasCargas($carga, $cargas));

        if ($influyente !== null) {
            return "La carga {$influyente->id} se descartó después de subirse otra: se necesita para verificar los tickets repetidos.";
        }

        return null;
    }

    private static function descartadaOFallida(ImportLog $carga): bool
    {
        return in_array($carga->status, [ImportStatus::Descartada, ImportStatus::Fallida], true);
    }

    /**
     * Cargas que cita alguna auditoría en snapshot_data.importaciones, anulada o no.
     *
     * @return array<int, true>
     */
    private static function cargasCitadasPorAuditorias(): array
    {
        $citadas = [];

        SorteoAudit::query()
            ->select(['id', 'snapshot_data'])
            ->lazyById(500)
            ->each(function (SorteoAudit $auditoria) use (&$citadas): void {
                foreach ($auditoria->snapshot_data['importaciones'] ?? [] as $importacion) {
                    if (is_numeric($importacion['id'] ?? null)) {
                        $citadas[(int) $importacion['id']] = true;
                    }
                }
            });

        return $citadas;
    }
}
