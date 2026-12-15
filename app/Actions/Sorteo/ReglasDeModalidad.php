<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Participantes\EnsureLatestImportCompleted;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\ImportStatus;
use App\Enums\ModalidadSorteo;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Lo que cambia según la modalidad del sorteo: de dónde salen los participantes, cómo se arma la lista,
 * cuándo está vigente, a quién se excluye, cómo se registra al ganador y qué se suma a la auditoría.
 *
 * La revisión previa (VerificarSorteoPosible) y el sorteo (ExecuteSorteoAction) consultan estas mismas reglas.
 * La elección del ganador no depende de la modalidad.
 *
 * El origen que devuelve verificarOrigen y reciben los demás métodos tiene una forma por modalidad:
 * en padrón, array{import_log_id: int|null}; en Poceada, array{importaciones: array<int, array{id: int, archivo: string, sha256: string, fechas_descartadas?: list<string>}>},
 * con las cargas que estaban confirmadas cuando se armó la lista de la instancia. `fechas_descartadas` figura solo
 * en las cargas a las que, al confirmarlas, se les descartaron los tickets de diarias ya sorteadas.
 *
 * En Poceada no se bloquea ninguna carga: el sorteo ya tiene bloqueados la instancia y el sorteo, y la
 * confirmación y el descarte bloquean las instancias pendientes y el sorteo antes que la carga (orden común:
 * instancias, sorteo, carga), así que mientras dure el sorteo ninguna carga se confirma ni se descarta.
 */
abstract class ReglasDeModalidad extends Action
{
    public const ARCHIVO_POCEADA_SIN_TERMINAR = 'Hay un archivo de la Poceada en proceso o sin confirmar. Confírmalo o descártalo antes de sortear.';

    public const LISTA_POCEADA_DESACTUALIZADA = 'La lista de la instancia está desactualizada: prepárala de nuevo.';

    public const LISTA_POCEADA_AL_DIA = 'La lista ya está preparada y al día: no hace falta volver a armarla.';

    /**
     * Revisa que el origen de los participantes esté completo y lo devuelve para el resto del sorteo.
     *
     * En Poceada rechaza mientras haya un archivo en proceso o por confirmar y, en la final, mientras quede
     * una diaria pendiente. Devuelve, por id, las cargas del sorteo que estaban confirmadas cuando se armó
     * la lista de la instancia: una confirmada después no entró en la lista (por ejemplo, si la instancia ya
     * tenía ganadores y su lista no se volvió a armar).
     *
     * @return array{import_log_id: int|null}|array{importaciones: array<int, array{id: int, archivo: string, sha256: string, fechas_descartadas?: list<string>}>}
     *
     * @throws RuntimeException Si la última importación del padrón no terminó de cargarse.
     * @throws Exception Si en Poceada hay un archivo sin terminar o, en la final, una diaria pendiente.
     */
    public static function verificarOrigen(InstanciaSorteo $instancia, Sorteo $sorteo): array
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => ['import_log_id' => EnsureLatestImportCompleted::execute($instancia->sorteo_id)?->id],
            ModalidadSorteo::Poceada => self::origenPoceada($instancia),
        };
    }

    /**
     * Rechaza el sorteo si la lista de la instancia se armó con un origen que ya no es el vigente.
     *
     * En Poceada la lista está vigente mientras tenga fecha de armado (y, en la final, las fechas de venta con
     * que se armó): la confirmación y el descarte de un archivo, y crear o editar una diaria, las borran en
     * las instancias que afectan.
     *
     * @param  array<string, mixed>  $origen  El que devolvió verificarOrigen
     *
     * @throws Exception Si la lista de la instancia quedó desactualizada.
     */
    public static function verificarVigencia(InstanciaSorteo $instancia, Sorteo $sorteo, array $origen): void
    {
        match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => self::exigirPadronVigente($instancia, $origen),
            ModalidadSorteo::Poceada => self::exigirListaPoceadaArmada($instancia),
        };
    }

    /**
     * Cartones que ya no pueden ganar en la instancia: en padrón, los ganadores de todo el sorteo; en
     * Poceada, solo los de la propia instancia (un ganador de una diaria puede volver a ganar en la final).
     *
     * @return Collection<int, string>
     */
    public static function cartonesExcluidos(InstanciaSorteo $instancia, Sorteo $sorteo): Collection
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => $sorteo->ganadores()->pluck('carton_number'),
            ModalidadSorteo::Poceada => $instancia->ganadores()->pluck('carton_number'),
        };
    }

    /**
     * Registra como ganadores a los participantes del cartón sorteado, con el premio que se sorteó.
     * En Poceada, el cartón es el número del ticket y el ganador es el ticket, sin persona.
     *
     * @param  array<string, mixed>  $origen  El que devolvió verificarOrigen
     * @return array<int, Ganador>
     *
     * @throws Exception Si el cartón sorteado no tiene participantes asociados o el ticket no está en un archivo confirmado.
     */
    public static function registrarGanadores(InstanciaSorteo $instancia, string $carton, PremioInstancia $premio, array $origen): array
    {
        return match ($instancia->sorteo->modalidad) {
            ModalidadSorteo::Padron => self::registrarTitularesDelPadron($instancia, $carton, $premio, $origen),
            ModalidadSorteo::Poceada => [self::registrarTicketGanador($instancia, $carton, $premio)],
        };
    }

    /**
     * Datos de la modalidad que se suman a la auditoría del sorteo. En Poceada incluye cuándo se armó la
     * lista (ISO-8601 con la zona horaria) y las cargas con que se armó; en la final, además, las fechas de
     * venta (Y-m-d) con que se armó su lista, las que ArmarListaPoceada guardó en ese momento.
     *
     * @param  array<string, mixed>  $origen  El que devolvió verificarOrigen
     * @return array<string, mixed>
     */
    public static function auditoria(InstanciaSorteo $instancia, Sorteo $sorteo, array $origen): array
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => ['modalidad' => ModalidadSorteo::Padron->value, 'import_log_id' => $origen['import_log_id']],
            ModalidadSorteo::Poceada => [
                'modalidad' => ModalidadSorteo::Poceada->value,
                'tipo_instancia' => $instancia->tipo?->value,
                'fecha_venta' => $instancia->fecha_venta?->format('Y-m-d'),
                'lista_armada_en' => $instancia->lista_armada_en?->toIso8601String(),
                'importaciones' => $origen['importaciones'],
                ...($instancia->esFinal() ? ['fechas_de_venta' => $instancia->lista_fechas_de_venta] : []),
            ],
        };
    }

    /**
     * Arma la lista de participantes de la instancia. En Poceada la arma un trabajo en cola, porque la
     * final puede tardar más que un pedido web; antes de encolarlo se rechaza, con el motivo, lo que el
     * trabajo no armaría.
     *
     * @return array{status: string, count: int|null, message: string}
     *
     * Mientras haya un sorteo en curso en el sorteo, se rechaza: cambiaría la lista que se está sorteando.
     *
     * @throws RuntimeException Si la instancia ya finalizó o el origen de los participantes no está completo.
     * @throws Exception Si en Poceada la instancia finalizó, tiene ganadores, es la final con diarias pendientes, hay un archivo sin terminar o la lista ya está al día.
     * @throws ValidationException Si hay un sorteo en curso.
     */
    public static function armarLista(InstanciaSorteo $instancia): array
    {
        ExigirSinSorteoEnCurso::execute($instancia->sorteo_id);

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
     * @return array{importaciones: array<int, array{id: int, archivo: string, sha256: string, fechas_descartadas?: list<string>}>}
     *
     * @throws Exception
     */
    private static function origenPoceada(InstanciaSorteo $instancia): array
    {
        $motivo = self::motivoDeOrigenPoceada($instancia);

        if ($motivo !== null) {
            throw new Exception($motivo);
        }

        $listaArmadaEn = $instancia->lista_armada_en;

        $importaciones = ImportLog::query()
            ->where('sorteo_id', $instancia->sorteo_id)
            ->where('status', ImportStatus::Completada)
            ->when(
                $listaArmadaEn !== null,
                fn ($query) => $query->where('confirmada_en', '<=', $listaArmadaEn),
                fn ($query) => $query->whereRaw('1 = 0'),
            )
            ->orderBy('id')
            ->get(['id', 'file_name', 'sha256', 'fechas_descartadas'])
            ->map(fn (ImportLog $import): array => ['id' => $import->id, 'archivo' => $import->file_name, 'sha256' => $import->sha256]
                + ($import->fechas_descartadas ? ['fechas_descartadas' => $import->fechas_descartadas] : []))
            ->all();

        return ['importaciones' => $importaciones];
    }

    /**
     * Por qué el origen de una instancia de Poceada todavía no sirve para sortear ni para armar su lista.
     */
    private static function motivoDeOrigenPoceada(InstanciaSorteo $instancia): ?string
    {
        if (ArmarListaPoceada::hayArchivoSinTerminar($instancia->sorteo_id)) {
            return self::ARCHIVO_POCEADA_SIN_TERMINAR;
        }

        if (! $instancia->esFinal()) {
            return null;
        }

        $diariasPendientes = ArmarListaPoceada::diariasPendientes($instancia->sorteo_id)
            ->orderBy('fecha_venta')
            ->orderBy('id')
            ->pluck('nombre');

        if ($diariasPendientes->isEmpty()) {
            return null;
        }

        return 'La final se sortea después de todas las diarias. Falta sortear: '.$diariasPendientes->implode(', ').'.';
    }

    /**
     * @throws Exception
     */
    private static function exigirListaPoceadaArmada(InstanciaSorteo $instancia): void
    {
        if (! $instancia->tieneListaPoceadaArmada()) {
            throw new Exception(self::LISTA_POCEADA_DESACTUALIZADA);
        }
    }

    /**
     * El ticket sorteado, de un archivo confirmado del sorteo, queda como ganador del premio.
     *
     * @throws Exception Si el ticket no figura en un archivo confirmado del sorteo.
     */
    private static function registrarTicketGanador(InstanciaSorteo $instancia, string $carton, PremioInstancia $premio): Ganador
    {
        $ticket = TicketPoceada::query()
            ->where('sorteo_id', $instancia->sorteo_id)
            ->where('id_ticket', $carton)
            ->whereHas('importLog', fn (Builder $import) => $import->where('status', ImportStatus::Completada))
            ->first();

        if ($ticket === null) {
            Log::error("Sorteo Error: el ticket {$carton} salió sorteado pero no figura en un archivo confirmado (Sorteo ID: {$instancia->sorteo_id}).");
            throw new Exception("Inconsistencia: el ticket ganador ({$carton}) no figura en un archivo confirmado.");
        }

        return Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => $carton,
            'premio_instancia_id' => $premio->id,
            'winning_position' => $premio->posicion,
            'inscripto_id' => null,
            'ticket_poceada_id' => $ticket->id,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * Borra el error de un armado anterior: mientras el trabajo arma la lista, el panel la muestra
     * preparándose y vuelve a consultar.
     *
     * Una lista ya armada y al día no se vuelve a armar: rearmar la final bloquea la instancia durante
     * decenas de segundos, y un sorteo iniciado en ese lapso esperaría. El trabajo, además, vuelve a
     * comprobarlo con la instancia bloqueada.
     *
     * @return array{status: string, count: null, message: string}
     *
     * @throws Exception Con el motivo, si el trabajo no armaría la lista.
     */
    private static function encolarListaPoceada(InstanciaSorteo $instancia): array
    {
        $motivo = ArmarListaPoceada::motivoParaNoArmar($instancia)
            ?? self::motivoDeOrigenPoceada($instancia)
            ?? ($instancia->necesitaArmarListaPoceada() ? null : self::LISTA_POCEADA_AL_DIA);

        if ($motivo !== null) {
            throw new Exception($motivo);
        }

        $instancia->update(['lista_error' => null]);

        PrepararListasDeSorteo::dispatch($instancia->sorteo_id, $instancia->id)->afterCommit();

        return ['status' => 'success', 'count' => null, 'message' => 'Se está preparando la lista de la instancia.'];
    }
}
