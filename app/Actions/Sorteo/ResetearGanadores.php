<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ResetearGanadores
 *
 * Borra los ganadores de un sorteo para volver a sortearlo. Es una acción excepcional (por ejemplo, un
 * sorteo realizado por error) y deja registro en la base: quién la hizo, cuándo, el motivo, cada ganador
 * borrado y cada auditoría anulada (RegistroAccion). Las auditorías no se borran: quedan marcadas como
 * anuladas por ese registro, así nadie toma por válido un resultado que se rehízo.
 *
 * Reabre las instancias y vacía sus listas: en padrón hay que volver a limpiar y cargar participantes; en
 * Poceada las listas se vuelven a armar solas con todos los archivos confirmados, incluidos los tickets que
 * llegaron después de sortearse cada diaria.
 *
 * Orden de bloqueo: instancias del sorteo por id y después el sorteo (el mismo que el resto del panel).
 */
abstract class ResetearGanadores extends Action
{
    public const CON_ENTREGAS = 'No se pueden resetear los ganadores: hay premios ya entregados.';

    /**
     * @return array{message: string, ganadores_reseteados: int, sorteo_id: int, registro_id?: int, auditorias_anuladas?: int, participantes_disponibles?: int}
     *
     * @throws ValidationException Si hay un sorteo en curso.
     * @throws Exception Si algún premio ya fue entregado.
     */
    public static function execute(int $sorteoId, string $motivo): array
    {
        return DB::transaction(function () use ($sorteoId, $motivo): array {
            $instancias = InstanciaSorteo::query()
                ->where('sorteo_id', $sorteoId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'nombre', 'estado']);

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($sorteoId);

            ExigirSinSorteoEnCurso::execute($sorteo->id);

            $instanciaIds = $instancias->pluck('id');
            $ganadores = Ganador::query()->whereIn('instancia_sorteo_id', $instanciaIds)->orderBy('id');

            if ((clone $ganadores)->has('entregaPremio')->exists()) {
                throw new Exception(self::CON_ENTREGAS);
            }

            $detalleGanadores = (clone $ganadores)
                ->get(['id', 'instancia_sorteo_id', 'carton_number', 'premio_instancia_id', 'winning_position', 'inscripto_id', 'ticket_poceada_id', 'user_id', 'created_at'])
                ->map(fn (Ganador $ganador): array => [
                    'id' => $ganador->id,
                    'instancia_sorteo_id' => $ganador->instancia_sorteo_id,
                    'carton_number' => $ganador->carton_number,
                    'premio_instancia_id' => $ganador->premio_instancia_id,
                    'posicion' => $ganador->winning_position,
                    'inscripto_id' => $ganador->inscripto_id,
                    'ticket_poceada_id' => $ganador->ticket_poceada_id,
                    'sorteado_por' => $ganador->user_id,
                    'sorteado_en' => $ganador->created_at?->toIso8601String(),
                ])
                ->all();

            if ($detalleGanadores === []) {
                return [
                    'message' => 'No hay ganadores para resetear en el sorteo seleccionado.',
                    'ganadores_reseteados' => 0,
                    'sorteo_id' => $sorteo->id,
                ];
            }

            $auditorias = SorteoAudit::query()
                ->whereIn('instancia_sorteo_id', $instanciaIds)
                ->whereNull('anulada_en')
                ->orderBy('id')
                ->get(['id', 'instancia_sorteo_id', 'winning_carton_number', 'snapshot_data']);

            $registro = RegistroAccion::create([
                'tipo' => RegistroAccion::RESETEO_DE_GANADORES,
                'user_id' => Auth::id(),
                'sorteo_id' => $sorteo->id,
                'motivo' => $motivo,
                'detalle' => [
                    'sorteo' => $sorteo->nombre,
                    'modalidad' => $sorteo->modalidad->value,
                    'ganadores' => $detalleGanadores,
                    'auditorias_anuladas' => $auditorias->map(fn (SorteoAudit $auditoria): array => [
                        'id' => $auditoria->id,
                        'instancia_sorteo_id' => $auditoria->instancia_sorteo_id,
                        'winning_carton_number' => $auditoria->winning_carton_number,
                        'posicion_sorteo' => $auditoria->snapshot_data['posicion_sorteo'] ?? null,
                    ])->all(),
                    'instancias_reabiertas' => $instancias
                        ->filter(fn (InstanciaSorteo $instancia): bool => $instancia->estado === InstanciaStatus::Finalizada)
                        ->map(fn (InstanciaSorteo $instancia): array => ['id' => $instancia->id, 'nombre' => $instancia->nombre])
                        ->values()
                        ->all(),
                ],
            ]);

            SorteoAudit::query()
                ->whereKey($auditorias->pluck('id'))
                ->update(['anulada_en' => now(), 'anulada_por_accion_id' => $registro->id]);

            $totalGanadores = $ganadores->delete();

            ParticipanteSorteo::query()->whereIn('instancia_sorteo_id', $instanciaIds)->delete();
            InstanciaSorteo::query()->whereKey($instanciaIds)->update([
                'estado' => InstanciaStatus::Pendiente,
                'import_log_id' => null,
                'lista_armada_en' => null,
                'lista_error' => null,
                'lista_fechas_de_venta' => null,
            ]);

            if ($sorteo->esPoceada()) {
                DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new PrepararListasDeSorteo($sorteo->id)), report: true));
            }

            Log::warning("Ganadores reseteados para sorteo ID: {$sorteo->id}", [
                'registro_accion_id' => $registro->id,
                'sorteo_id' => $sorteo->id,
                'user_id' => Auth::id(),
                'motivo' => $motivo,
                'total_ganadores_reseteados' => $totalGanadores,
                'ganadores' => $detalleGanadores,
                'auditorias_anuladas' => $auditorias->pluck('id')->all(),
            ]);

            return [
                'message' => "Se resetearon {$totalGanadores} ganadores del sorteo. Quedó registrado quién lo hizo y el motivo.",
                'ganadores_reseteados' => $totalGanadores,
                'sorteo_id' => $sorteo->id,
                'registro_id' => $registro->id,
                'auditorias_anuladas' => $auditorias->count(),
                'participantes_disponibles' => $sorteo->esPoceada() ? 0 : Inscripto::query()->where('sorteo_id', $sorteo->id)->count(),
            ];
        });
    }
}
