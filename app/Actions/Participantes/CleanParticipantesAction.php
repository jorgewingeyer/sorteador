<?php

namespace App\Actions\Participantes;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CleanParticipantesAction extends Action
{
    /**
     * Limpia y recarga la tabla de participantes_sorteo para una instancia específica.
     *
     * Rechaza la carga si la instancia ya finalizó o si el último import del sorteo no está completo.
     *
     * 1. Elimina registros previos de esa instancia.
     * 2. Obtiene inscriptos únicos del sorteo padre filtrados por el último import.
     * 3. Filtra cartones que ya ganaron en CUALQUIER instancia del mismo sorteo padre.
     * 4. Inserta masivamente en participantes_sorteo.
     * 5. Registra en la instancia el import con el que se armó la lista.
     */
    public static function execute(int $instanciaSorteoId): array
    {
        return DB::transaction(function () use ($instanciaSorteoId): array {
            $instancia = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instanciaSorteoId);

            if ($instancia->estado === InstanciaStatus::Finalizada) {
                throw new RuntimeException('La instancia ya finalizó: no se puede volver a armar su lista de participantes.');
            }

            $sorteoId = $instancia->sorteo_id;
            $latestImportLogId = EnsureLatestImportCompleted::execute($sorteoId)?->id;

            Log::info("Iniciando limpieza de participantes para instancia {$instanciaSorteoId} (Sorteo {$sorteoId})", [
                'latest_import_log_id' => $latestImportLogId,
            ]);

            // 1. Limpiar tabla de participantes para esta instancia (Truncado lógico)
            DB::table('participantes_sorteo')->where('instancia_sorteo_id', $instanciaSorteoId)->delete();

            // 2. Obtener lista negra de ganadores (Cartones que ya ganaron en este sorteo global)
            // Buscamos ganadores de TODAS las instancias que pertenezcan al mismo sorteo padre
            $cartonesGanadores = DB::table('ganadores')
                ->join('instancias_sorteo', 'ganadores.instancia_sorteo_id', '=', 'instancias_sorteo.id')
                ->where('instancias_sorteo.sorteo_id', $sorteoId)
                ->pluck('ganadores.carton_number')
                ->toArray();

            // 3. Preparar query de inscriptos únicos del último CSV excluyendo ganadores.
            // Filtramos por import_log_id más reciente para excluir participantes de importaciones
            // antiguas que ya no aparecen en el padrón oficial actual.
            $query = Inscripto::where('sorteo_id', $sorteoId)
                ->where('import_log_id', $latestImportLogId)
                ->select('carton_number')
                ->distinct();

            if (! empty($cartonesGanadores)) {
                $query->whereNotIn('carton_number', $cartonesGanadores);
            }

            // Usamos cursor para manejo eficiente de memoria si son muchos
            $count = 0;
            $batchSize = 1000;
            $batch = [];

            foreach ($query->cursor() as $inscripto) {
                $batch[] = [
                    'instancia_sorteo_id' => $instanciaSorteoId,
                    'carton_number' => $inscripto->carton_number,
                    'procesado_en' => now(),
                ];

                if (count($batch) >= $batchSize) {
                    DB::table('participantes_sorteo')->insert($batch);
                    $count += count($batch);
                    $batch = [];
                }
            }

            if (! empty($batch)) {
                DB::table('participantes_sorteo')->insert($batch);
                $count += count($batch);
            }

            // 5. Recordar con qué padrón se armó la lista: el sorteo se rechaza si después hay uno más nuevo.
            $instancia->update(['import_log_id' => $latestImportLogId]);

            Log::info("Finalizada limpieza. Total participantes habilitados: {$count}");

            return [
                'status' => 'success',
                'count' => $count,
                'message' => "Se han habilitado {$count} cartones únicos para el sorteo.",
            ];
        });
    }
}
