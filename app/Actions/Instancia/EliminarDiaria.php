<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Models\InstanciaSorteo;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * EliminarDiaria
 *
 * Elimina una diaria de Poceada creada por error (por ejemplo, para un día sin ventas): sin tickets
 * nunca se puede sortear y, mientras esté pendiente, la final la espera.
 */
abstract class EliminarDiaria extends Action
{
    public const SOLO_DIARIAS = 'Solo se pueden eliminar las diarias de un sorteo Poceada.';

    public const FINALIZADA = 'La diaria ya finalizó: no se puede eliminar.';

    public const CON_GANADORES = 'La diaria ya tiene ganadores: no se puede eliminar.';

    public const CON_AUDITORIA = 'La diaria ya se sorteó y su auditoría se conserva: no se puede eliminar.';

    public const SORTEO_EN_CURSO = ExigirSinSorteoEnCurso::SORTEO_EN_CURSO;

    /**
     * Elimina la diaria con sus premios asignados y su lista (se borran en cascada; el catálogo de
     * premios no cambia) y deja en registro_acciones quién la eliminó y sus datos. Sus tickets quedan guardados, pero sin diaria dejan de participar: la lista de
     * la final queda desactualizada y se vuelve a armar cuando no quedan diarias pendientes.
     *
     * Bloquea primero las instancias pendientes y la diaria, por id, y después el sorteo (orden común:
     * instancias, sorteo, carga), y vuelve a verificar todo con lo bloqueado.
     *
     * @throws ValidationException Si no es una diaria pendiente de Poceada, ya tiene ganadores o auditoría, o hay un sorteo en curso.
     */
    public static function execute(InstanciaSorteo $instancia): void
    {
        DB::transaction(function () use ($instancia): void {
            ConfirmarImportacionPoceada::bloquearInstanciasPendientes($instancia->sorteo_id, $instancia->id);

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($instancia->sorteo_id);
            $diaria = InstanciaSorteo::query()->findOrFail($instancia->id);

            $motivo = self::motivo($diaria, $sorteo, $diaria->ganadores()->exists(), $diaria->auditorias()->exists())
                ?? (TurnoDeSorteo::enCurso($sorteo->id) ? self::SORTEO_EN_CURSO : null);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['error' => [$motivo]]);
            }

            $diaria->delete();

            ArmarListaPoceada::invalidarListaDeLaFinal($sorteo->id);

            // Cambia qué tickets participan de la promoción: queda registro de quién la eliminó.
            $detalle = [
                'instancia_id' => $diaria->id,
                'nombre' => $diaria->nombre,
                'fecha_venta' => $diaria->fecha_venta?->toDateString(),
                'fecha_ejecucion' => $diaria->fecha_ejecucion?->toIso8601String(),
            ];

            RegistroAccion::create([
                'tipo' => RegistroAccion::DIARIA_ELIMINADA,
                'user_id' => Auth::id(),
                'sorteo_id' => $sorteo->id,
                'detalle' => $detalle,
            ]);

            Log::info("Diaria {$diaria->id} eliminada", ['user_id' => Auth::id(), 'sorteo_id' => $sorteo->id, ...$detalle]);

            ConfirmarImportacionPoceada::despacharArmadoDeListas($sorteo->id);
        });
    }

    /**
     * Por qué no se puede eliminar la instancia, o null si se puede. No mira el turno de sorteo: el panel
     * lo usa para mostrar la acción y execute() lo verifica aparte.
     */
    public static function motivo(InstanciaSorteo $instancia, Sorteo $sorteo, bool $tieneGanadores, bool $tieneAuditoria): ?string
    {
        return match (true) {
            ! $sorteo->esPoceada() || $instancia->tipo !== TipoInstancia::Diaria => self::SOLO_DIARIAS,
            $instancia->estado !== InstanciaStatus::Pendiente => self::FINALIZADA,
            $tieneGanadores => self::CON_GANADORES,
            $tieneAuditoria => self::CON_AUDITORIA,
            default => null,
        };
    }
}
