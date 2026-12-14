<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * CerrarInstancia
 *
 * Finaliza a mano una instancia que ya sorteó al menos un premio y no puede seguir: no le quedan
 * participantes habilitados (por ejemplo, una diaria con menos tickets que premios) o no le quedan premios
 * por sortear. Solo un sorteo finaliza una instancia, así que sin esto quedaría pendiente para siempre y,
 * en Poceada, la final la esperaría.
 *
 * Los premios que no se sortearon quedan sin ganador. Queda registro en la base de quién la cerró, el
 * motivo y qué quedó sin sortear. Al finalizar, el evento del modelo arma las listas que la esperaban.
 *
 * Orden de bloqueo: instancias pendientes y la cerrada, por id, y después el sorteo (orden común).
 */
abstract class CerrarInstancia extends Action
{
    public const FINALIZADA = 'La instancia ya finalizó.';

    public const SIN_GANADORES = 'La instancia todavía no tiene ganadores: no hay nada que cerrar. Si es una diaria creada por error, elimínala.';

    public const PUEDE_SEGUIR = 'La instancia todavía puede sortear: le quedan premios y participantes.';

    /**
     * Por qué no se puede cerrar la instancia, o null si se puede. No mira el turno de sorteo.
     */
    public static function motivo(InstanciaSorteo $instancia, Sorteo $sorteo): ?string
    {
        if ($instancia->estado === InstanciaStatus::Finalizada) {
            return self::FINALIZADA;
        }

        if (! $instancia->ganadores()->exists()) {
            return self::SIN_GANADORES;
        }

        if (CupoDePremios::quedanPremios($instancia) && self::participantesHabilitados($instancia, $sorteo) > 0) {
            return self::PUEDE_SEGUIR;
        }

        return null;
    }

    /**
     * @throws ValidationException Si no se puede cerrar o hay un sorteo en curso.
     */
    public static function execute(InstanciaSorteo $instancia, string $motivo): void
    {
        DB::transaction(function () use ($instancia, $motivo): void {
            ConfirmarImportacionPoceada::bloquearInstanciasPendientes($instancia->sorteo_id, $instancia->id);

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($instancia->sorteo_id);

            ExigirSinSorteoEnCurso::execute($sorteo->id);

            $actual = InstanciaSorteo::query()->findOrFail($instancia->id);
            $rechazo = self::motivo($actual, $sorteo);

            if ($rechazo !== null) {
                throw ValidationException::withMessages(['error' => [$rechazo]]);
            }

            $cartonesPorPremio = CupoDePremios::cartonesPorPremio($actual);
            $sinSortear = $actual->premiosInstancia()->with('premio')->orderBy('posicion')->get()
                ->map(fn ($premio): array => [
                    'posicion' => $premio->posicion,
                    'premio' => $premio->premio?->nombre,
                    'sin_ganador' => max(0, ($premio->cantidad ?? 1) - ($cartonesPorPremio[$premio->id] ?? 0)),
                ])
                ->filter(fn (array $premio): bool => $premio['sin_ganador'] > 0)
                ->values()
                ->all();

            $actual->update(['estado' => InstanciaStatus::Finalizada]);

            $registro = RegistroAccion::create([
                'tipo' => RegistroAccion::CIERRE_DE_INSTANCIA,
                'user_id' => Auth::id(),
                'sorteo_id' => $sorteo->id,
                'instancia_sorteo_id' => $actual->id,
                'motivo' => $motivo,
                'detalle' => [
                    'instancia' => $actual->nombre,
                    'premios_sin_ganador' => $sinSortear,
                    'participantes_restantes' => self::participantesHabilitados($actual, $sorteo),
                ],
            ]);

            Log::info("Instancia {$actual->id} cerrada a mano", [
                'registro_accion_id' => $registro->id,
                'user_id' => Auth::id(),
                'motivo' => $motivo,
            ]);
        });
    }

    /**
     * Participantes de la lista que todavía pueden ganar: sin los cartones que la modalidad excluye.
     */
    private static function participantesHabilitados(InstanciaSorteo $instancia, Sorteo $sorteo): int
    {
        return ParticipanteSorteo::query()
            ->where('instancia_sorteo_id', $instancia->id)
            ->whereNotIn('carton_number', ReglasDeModalidad::cartonesExcluidos($instancia, $sorteo))
            ->count();
    }
}
