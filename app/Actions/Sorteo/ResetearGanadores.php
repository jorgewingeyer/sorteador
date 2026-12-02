<?php

namespace App\Actions\Sorteo;

use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ResetearGanadores
{
    /**
     * Resetea los ganadores de un sorteo específico o de todos los sorteos visibles.
     *
     * Reabre las instancias y vacía sus listas de participantes, que deben volver a limpiarse
     * antes de sortear. Se rechaza si hay premios ya entregados.
     *
     * ADVERTENCIA: Esta acción elimina el registro de los ganadores.
     * Úsala con precaución.
     *
     * @param  int|null  $sorteoId  ID del sorteo (null = resetear todos los visibles)
     * @return array<string, mixed>
     *
     * @throws Exception Si algún premio ya fue entregado.
     */
    public static function execute(?int $sorteoId = null): array
    {
        return DB::transaction(function () use ($sorteoId): array {
            $instancias = InstanciaSorteo::query()
                ->when(
                    $sorteoId !== null,
                    fn ($query) => $query->where('sorteo_id', $sorteoId),
                    fn ($query) => $query->whereHas('sorteo', fn ($query) => $query->whereNull('hidden_at'))
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            $ganadores = Ganador::whereIn('instancia_sorteo_id', $instancias);

            if ((clone $ganadores)->has('entregaPremio')->exists()) {
                throw new Exception('No se pueden resetear los ganadores: hay premios ya entregados.');
            }

            $totalGanadores = $ganadores->delete();

            ParticipanteSorteo::whereIn('instancia_sorteo_id', $instancias)->delete();
            InstanciaSorteo::whereIn('id', $instancias)->update([
                'estado' => InstanciaStatus::Pendiente,
                'import_log_id' => null,
            ]);

            if ($totalGanadores === 0) {
                return [
                    'message' => $sorteoId
                        ? 'No hay ganadores para resetear en el sorteo seleccionado.'
                        : 'No hay ganadores para resetear.',
                    'ganadores_reseteados' => 0,
                    'sorteo_id' => $sorteoId,
                ];
            }

            // Registrar en logs para auditoría
            Log::warning($sorteoId ? "Ganadores reseteados para sorteo ID: {$sorteoId}" : 'Todos los ganadores reseteados', [
                'sorteo_id' => $sorteoId,
                'user_id' => Auth::id(),
                'total_ganadores_reseteados' => $totalGanadores,
                'timestamp' => now()->toIso8601String(),
            ]);

            return [
                'message' => $sorteoId
                    ? 'Los ganadores del sorteo han sido reseteados exitosamente.'
                    : 'Todos los ganadores han sido reseteados exitosamente.',
                'ganadores_reseteados' => $totalGanadores,
                'sorteo_id' => $sorteoId,
                'participantes_disponibles' => Inscripto::when(
                    $sorteoId,
                    fn ($query) => $query->where('sorteo_id', $sorteoId)
                )->count(),
            ];
        });
    }
}
