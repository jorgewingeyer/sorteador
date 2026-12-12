<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Participantes\EnsureLatestImportCompleted;
use App\Enums\ModalidadSorteo;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Lo que cambia según la modalidad del sorteo: de dónde salen los participantes, cómo se arma la lista,
 * cuándo está vigente, a quién se excluye, cómo se registra al ganador y qué se suma a la auditoría.
 *
 * La revisión previa (VerificarSorteoPosible) y el sorteo (ExecuteSorteoAction) consultan estas mismas reglas.
 * La elección del ganador no depende de la modalidad.
 */
abstract class ReglasDeModalidad extends Action
{
    /**
     * Revisa que el origen de los participantes esté completo y lo devuelve para el resto del sorteo.
     *
     * @return array{import_log_id: int|null}
     *
     * @throws RuntimeException Si la última importación del padrón no terminó de cargarse.
     */
    public static function verificarOrigen(InstanciaSorteo $instancia, Sorteo $sorteo): array
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => ['import_log_id' => EnsureLatestImportCompleted::execute($instancia->sorteo_id)?->id],
            ModalidadSorteo::Poceada => throw self::modalidadNoDisponible(),
        };
    }

    /**
     * Rechaza el sorteo si la lista de la instancia se armó con un origen que ya no es el vigente.
     *
     * @param  array{import_log_id: int|null}  $origen
     *
     * @throws Exception Si la lista de la instancia quedó desactualizada.
     */
    public static function verificarVigencia(InstanciaSorteo $instancia, Sorteo $sorteo, array $origen): void
    {
        match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => self::exigirPadronVigente($instancia, $origen),
            ModalidadSorteo::Poceada => throw self::modalidadNoDisponible(),
        };
    }

    /**
     * Cartones que ya no pueden ganar en la instancia.
     *
     * @return Collection<int, string>
     */
    public static function cartonesExcluidos(InstanciaSorteo $instancia, Sorteo $sorteo): Collection
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => $sorteo->ganadores()->pluck('carton_number'),
            ModalidadSorteo::Poceada => throw self::modalidadNoDisponible(),
        };
    }

    /**
     * Registra como ganadores a los participantes del cartón sorteado, con el premio que se sorteó.
     *
     * @param  array{import_log_id: int|null}  $origen
     * @return array<int, Ganador>
     *
     * @throws Exception Si el cartón sorteado no tiene participantes asociados.
     */
    public static function registrarGanadores(InstanciaSorteo $instancia, string $carton, PremioInstancia $premio, array $origen): array
    {
        return match ($instancia->sorteo->modalidad) {
            ModalidadSorteo::Padron => self::registrarTitularesDelPadron($instancia, $carton, $premio, $origen),
            ModalidadSorteo::Poceada => throw self::modalidadNoDisponible(),
        };
    }

    /**
     * Datos de la modalidad que se suman a la auditoría del sorteo.
     *
     * @param  array{import_log_id: int|null}  $origen
     * @return array<string, mixed>
     */
    public static function auditoria(InstanciaSorteo $instancia, Sorteo $sorteo, array $origen): array
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => ['modalidad' => ModalidadSorteo::Padron->value, 'import_log_id' => $origen['import_log_id']],
            ModalidadSorteo::Poceada => throw self::modalidadNoDisponible(),
        };
    }

    /**
     * Arma la lista de participantes de la instancia. En Poceada la arma un trabajo en cola, porque la
     * final puede tardar más que un pedido web.
     *
     * @return array{status: string, count: int|null, message: string}
     *
     * @throws RuntimeException Si la instancia ya finalizó o el origen de los participantes no está completo.
     */
    public static function armarLista(InstanciaSorteo $instancia): array
    {
        return match ($instancia->sorteo->modalidad) {
            ModalidadSorteo::Padron => CleanParticipantesAction::execute($instancia->id),
            ModalidadSorteo::Poceada => self::encolarListaPoceada($instancia),
        };
    }

    /**
     * @param  array{import_log_id: int|null}  $origen
     *
     * @throws Exception
     */
    private static function exigirPadronVigente(InstanciaSorteo $instancia, array $origen): void
    {
        if ($instancia->import_log_id !== $origen['import_log_id']) {
            throw new Exception('La lista de participantes se armó con un padrón anterior. Vuelva a limpiar y cargar participantes.');
        }
    }

    /**
     * Todos los titulares de ese cartón en el padrón vigente.
     *
     * @param  array{import_log_id: int|null}  $origen
     * @return array<int, Ganador>
     *
     * @throws Exception
     */
    private static function registrarTitularesDelPadron(InstanciaSorteo $instancia, string $carton, PremioInstancia $premio, array $origen): array
    {
        $inscriptosGanadores = Inscripto::where('sorteo_id', $instancia->sorteo_id)
            ->where('carton_number', $carton)
            ->where('import_log_id', $origen['import_log_id'])
            ->get();

        if ($inscriptosGanadores->isEmpty()) {
            Log::error("Sorteo Error: El cartón {$carton} salió sorteado pero no se encontró en la tabla de inscriptos (Sorteo ID: {$instancia->sorteo_id}).");
            throw new Exception("Inconsistencia: El cartón ganador ({$carton}) no tiene datos de inscripto asociados.");
        }

        $ganadoresRegistrados = [];

        foreach ($inscriptosGanadores as $inscripto) {
            $ganadoresRegistrados[] = Ganador::create([
                'instancia_sorteo_id' => $instancia->id,
                'carton_number' => $carton,
                'premio_instancia_id' => $premio->id,
                'winning_position' => $premio->posicion,
                'inscripto_id' => $inscripto->id,
                'user_id' => Auth::id(),
            ]);
        }

        return $ganadoresRegistrados;
    }

    /**
     * @return array{status: string, count: null, message: string}
     */
    private static function encolarListaPoceada(InstanciaSorteo $instancia): array
    {
        PrepararListasDeSorteo::dispatch($instancia->sorteo_id, $instancia->id)->afterCommit();

        return ['status' => 'success', 'count' => null, 'message' => 'Se está preparando la lista de la instancia.'];
    }

    private static function modalidadNoDisponible(): RuntimeException
    {
        return new RuntimeException('La modalidad Estímulo Poceada todavía no está disponible.');
    }
}
