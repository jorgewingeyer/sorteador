<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * ArmarListaPoceada
 *
 * Arma la lista de participantes de una instancia de Poceada con los tickets de los archivos confirmados:
 * en una diaria, los vendidos en su fecha de venta; en la final, los vendidos en la fecha de venta de
 * alguna diaria del sorteo (en cualquier estado), también los que ya ganaron una diaria, y, si la final tiene
 * fecha de venta, los vendidos ese día. Un ticket vendido en otro día no participa en ningún sorteo. La lista queda ordenada por número de ticket, así es
 * función de los archivos confirmados y de las fechas de las diarias, y se puede recalcular desde los originales.
 *
 * Bloquea solo la instancia, que va primera en el orden común de bloqueo (instancias, sorteo, carga). Una
 * confirmación o un descarte bloquean primero las instancias pendientes, así que esperan al armado o el
 * armado los espera a ellos, y nunca ve una carga a medio confirmar o descartar. Lo mismo pasa al crear o
 * editar una diaria (StoreInstanciaSorteo, UpdateInstancia), que cambia las fechas de venta de la final.
 */
abstract class ArmarListaPoceada extends Action
{
    public const INSTANCIA_FINALIZADA = 'La instancia ya finalizó: no se puede volver a armar su lista.';

    public const INSTANCIA_CON_GANADORES = 'La instancia ya tiene ganadores: su lista no se vuelve a armar.';

    public const NO_ES_POCEADA = 'La instancia no es de un sorteo de modalidad Estímulo Poceada.';

    public const DIARIA_SIN_FECHA_DE_VENTA = 'La diaria no tiene fecha de venta: no se puede armar su lista.';

    public const LISTA_DESORDENADA = 'La lista no quedó ordenada por número de ticket.';

    /** Comienzo del error que queda en la instancia cuando su lista no se pudo armar. */
    public const LISTA_FALLIDA = 'No se pudo preparar la lista.';

    /** Lo que sigue a LISTA_FALLIDA cuando la causa no es uno de los motivos propios del armado. */
    public const REINTENTAR = 'Vuelve a intentarlo con "Preparar lista".';

    /**
     * Vuelve a armar la lista de la instancia.
     *
     * @return int Cantidad de tickets de la lista
     *
     * @throws RuntimeException Si la instancia finalizó, ya tiene ganadores, no es de Poceada, es una diaria sin
     *                          fecha de venta o la lista no quedó ordenada por ticket.
     */
    public static function execute(int $instanciaId): int
    {
        return DB::transaction(function () use ($instanciaId): int {
            $instancia = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instanciaId);

            $motivo = self::motivoParaNoArmar($instancia);

            if ($motivo !== null) {
                throw new RuntimeException($motivo);
            }

            return self::armar($instancia);
        });
    }

    /**
     * Arma las listas que faltan en el sorteo: las diarias pendientes y sin ganadores con la lista
     * desactualizada (o cuyo último armado falló) y, cuando ya no quedan diarias pendientes, la final.
     * Mientras haya un archivo en proceso o por confirmar no arma nada. Si una falla, la registra en el log,
     * reporta la excepción, deja el motivo en lista_error de la instancia y sigue con las demás.
     *
     * Con $instanciaId arma solo esa instancia, con las mismas condiciones: una lista al día no se vuelve a
     * armar (un pedido que llega mientras corre el armado automático no repite el trabajo).
     *
     * @return int Cantidad de listas armadas
     */
    public static function pendientes(int $sorteoId, ?int $instanciaId = null): int
    {
        if (self::hayArchivoSinTerminar($sorteoId)) {
            return 0;
        }

        $hayDiariasPendientes = self::diariasPendientes($sorteoId)->exists();

        return InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('estado', InstanciaStatus::Pendiente)
            ->whereDoesntHave('ganadores')
            ->where(function ($query) use ($hayDiariasPendientes): void {
                $query->where('tipo', TipoInstancia::Diaria);

                if (! $hayDiariasPendientes) {
                    $query->orWhere('tipo', TipoInstancia::Final);
                }
            })
            ->where(fn ($desactualizada) => $desactualizada->whereNull('lista_armada_en')
                ->orWhereNotNull('lista_error')
                ->orWhere(fn ($final) => $final->where('tipo', TipoInstancia::Final)->whereNull('lista_fechas_de_venta')))
            ->when($instanciaId !== null, fn ($query) => $query->whereKey($instanciaId))
            ->orderBy('id')
            ->pluck('id')
            ->filter(fn (int $id): bool => self::armarSiCorresponde($id))
            ->count();
    }

    /**
     * Si el sorteo tiene un archivo en proceso o por confirmar. Mientras tanto no se arma ni se sortea ninguna lista.
     */
    public static function hayArchivoSinTerminar(int $sorteoId): bool
    {
        return ImportLog::query()
            ->where('sorteo_id', $sorteoId)
            ->whereIn('status', [ImportStatus::Procesando, ImportStatus::PorConfirmar])
            ->exists();
    }

    /**
     * Diarias del sorteo que todavía no finalizaron. Mientras quede una, la final no se arma ni se sortea.
     *
     * @return EloquentBuilder<InstanciaSorteo>
     */
    public static function diariasPendientes(int $sorteoId): EloquentBuilder
    {
        return InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('tipo', TipoInstancia::Diaria)
            ->where('estado', InstanciaStatus::Pendiente);
    }

    /**
     * Fechas de venta (Y-m-d, ordenadas) de las diarias del sorteo, en cualquier estado: los tickets que
     * participan de la promoción. La final se arma con los tickets de estas fechas.
     *
     * @return list<string>
     */
    public static function fechasDeVentaDeLasDiarias(int $sorteoId): array
    {
        return InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('tipo', TipoInstancia::Diaria)
            ->whereNotNull('fecha_venta')
            ->orderBy('fecha_venta')
            ->pluck('fecha_venta')
            ->map(fn ($fecha): string => $fecha->toDateString())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Fechas de venta (Y-m-d, ordenadas) cuyos tickets juegan la final: las de las diarias y, si la final
     * tiene fecha de venta, también esa (un día adicional, por ejemplo el de la final, cuyas ventas juegan
     * solo la final).
     *
     * @return list<string>
     */
    public static function fechasDeVentaDeLaFinal(InstanciaSorteo $final): array
    {
        $fechas = self::fechasDeVentaDeLasDiarias($final->sorteo_id);

        if ($final->fecha_venta !== null) {
            $fechas[] = $final->fecha_venta->toDateString();
        }

        $fechas = array_values(array_unique($fechas));
        sort($fechas);

        return $fechas;
    }

    /**
     * Las fechas de venta de las diarias deciden qué tickets van en la final: cuando cambian, la lista de la
     * final queda desactualizada (sin fecha de armado ni fechas de venta guardadas) mientras no tenga
     * ganadores, y se vuelve a armar cuando no quedan diarias pendientes. Se llama con las instancias
     * pendientes ya bloqueadas (orden común: instancias, sorteo, carga).
     */
    public static function invalidarListaDeLaFinal(int $sorteoId): void
    {
        InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->where('tipo', TipoInstancia::Final)
            ->where('estado', InstanciaStatus::Pendiente)
            ->whereDoesntHave('ganadores')
            ->update(['lista_armada_en' => null, 'lista_error' => null, 'lista_fechas_de_venta' => null]);
    }

    /**
     * Arma la lista si, con la instancia ya bloqueada, sigue pendiente, sin ganadores y hay que armarla
     * (desactualizada o con un armado fallido).
     */
    private static function armarSiCorresponde(int $instanciaId): bool
    {
        try {
            return DB::transaction(function () use ($instanciaId): bool {
                $instancia = InstanciaSorteo::query()->lockForUpdate()->findOrFail($instanciaId);

                if (self::motivoParaNoArmar($instancia) !== null || ! $instancia->necesitaArmarListaPoceada()) {
                    return false;
                }

                self::armar($instancia);

                return true;
            });
        } catch (Throwable $e) {
            Log::error("No se pudo preparar la lista de la instancia {$instanciaId}", ['message' => $e->getMessage()]);
            report($e);

            $mensaje = self::mensajeDeFalla($e);

            rescue(fn () => InstanciaSorteo::query()->whereKey($instanciaId)->update(['lista_error' => $mensaje]), report: true);

            return false;
        }
    }

    /**
     * Mensaje corto para el panel: con el motivo si es uno de los propios del armado; si no, sin detalles
     * técnicos (la excepción queda reportada).
     */
    private static function mensajeDeFalla(Throwable $e): string
    {
        $motivosPropios = [self::NO_ES_POCEADA, self::DIARIA_SIN_FECHA_DE_VENTA, self::LISTA_DESORDENADA];

        if ($e instanceof RuntimeException && in_array($e->getMessage(), $motivosPropios, true)) {
            return self::LISTA_FALLIDA.' '.$e->getMessage();
        }

        return self::LISTA_FALLIDA.' '.self::REINTENTAR;
    }

    /**
     * Una lista de Poceada se arma solo antes del primer sorteo de la instancia.
     */
    public static function motivoParaNoArmar(InstanciaSorteo $instancia): ?string
    {
        if ($instancia->estado === InstanciaStatus::Finalizada) {
            return self::INSTANCIA_FINALIZADA;
        }

        if ($instancia->ganadores()->exists()) {
            return self::INSTANCIA_CON_GANADORES;
        }

        return null;
    }

    /**
     * Reemplaza la lista de la instancia bloqueada. Los tickets pasan de tabla a tabla en una sola
     * sentencia, sin traerlos a PHP. Las fechas de venta de la final van como valores, no como un cruce
     * con las instancias, y quedan guardadas en la final junto con la fecha de armado: son las que registra
     * su auditoría. Las diarias guardan null.
     *
     * @throws RuntimeException Si la instancia no es de Poceada, es una diaria sin fecha de venta o la lista no quedó ordenada por número de ticket.
     */
    private static function armar(InstanciaSorteo $instancia): int
    {
        self::exigirInstanciaFiltrable($instancia);

        DB::table('participantes_sorteo')->where('instancia_sorteo_id', $instancia->id)->delete();

        $fechasDeVenta = $instancia->esFinal() ? self::fechasDeVentaDeLaFinal($instancia) : null;

        $tickets = DB::table('tickets_poceada')
            ->join('import_logs', 'import_logs.id', '=', 'tickets_poceada.import_log_id')
            ->where('tickets_poceada.sorteo_id', $instancia->sorteo_id)
            ->where('import_logs.status', ImportStatus::Completada)
            ->when(! $instancia->esFinal(), fn (Builder $query) => $query->whereDate('tickets_poceada.fecha_venta', $instancia->fecha_venta?->toDateString()))
            ->when($fechasDeVenta !== null, fn (Builder $query) => $query->where(
                fn (Builder $porFecha) => ConfirmarImportacionPoceada::conFechaDeVentaEn($porFecha, $fechasDeVenta, 'tickets_poceada.fecha_venta'),
            ))
            ->selectRaw('? as instancia_sorteo_id', [$instancia->id])
            ->addSelect('tickets_poceada.id_ticket')
            ->selectRaw('? as procesado_en', [now()])
            ->orderBy('tickets_poceada.id_ticket');

        $cantidad = DB::table('participantes_sorteo')->insertUsing(['instancia_sorteo_id', 'carton_number', 'procesado_en'], $tickets);

        if (self::ticketsFueraDeOrden($instancia->id) > 0) {
            throw new RuntimeException(self::LISTA_DESORDENADA);
        }

        $instancia->update(['lista_armada_en' => now(), 'lista_error' => null, 'import_log_id' => null, 'lista_fechas_de_venta' => $fechasDeVenta]);

        return $cantidad;
    }

    /**
     * La lista sale de los tickets del sorteo y, en una diaria, de su fecha de venta: sin una de las dos no se sabe qué tickets van.
     *
     * @throws RuntimeException
     */
    private static function exigirInstanciaFiltrable(InstanciaSorteo $instancia): void
    {
        if (! $instancia->sorteo->esPoceada()) {
            throw new RuntimeException(self::NO_ES_POCEADA);
        }

        if (! $instancia->esFinal() && $instancia->fecha_venta === null) {
            throw new RuntimeException(self::DIARIA_SIN_FECHA_DE_VENTA);
        }
    }

    /**
     * Cuántos tickets de la lista, recorrida por id (el orden en que se sortea), tienen un número menor que el anterior.
     */
    private static function ticketsFueraDeOrden(int $instanciaId): int
    {
        $lista = DB::table('participantes_sorteo')
            ->where('instancia_sorteo_id', $instanciaId)
            ->select('carton_number')
            ->selectRaw('LAG(carton_number) OVER (ORDER BY id) AS anterior');

        return DB::query()->fromSub($lista, 'lista')->whereColumn('carton_number', '<', 'anterior')->count();
    }
}
