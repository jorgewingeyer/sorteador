<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use App\Models\SorteoAudit;
use Illuminate\Support\Collection;

/**
 * De dónde salió cada ganador de una instancia: la posición sorteada y, en Poceada, su id en la lista y el
 * rango de ids de esa lista (participantes_sorteo). Es informativo y solo lee.
 *
 * El ganador se borra de la lista al salir sorteado, así que su id se deduce de la posición que guarda la
 * auditoría. En padrón no se informan ids: la lista puede perder cartones que ganaron en otra instancia.
 */
abstract class DatosDelSorteo extends Action
{
    /**
     * Las posiciones se cuentan desde 1 y sobre la lista tal como estaba en ese sorteo, sin los ganadores anteriores.
     *
     * @return array<array-key, array{posicion: int, participantes: int, lista: array{id: int, desde: int, hasta: int}|null}> Por cartón
     */
    public static function execute(InstanciaSorteo $instancia): array
    {
        $auditorias = $instancia->auditorias()
            ->whereNull('anulada_en')
            ->orderBy('id')
            ->get(['id', 'winning_carton_number', 'participants_pool_size', 'snapshot_data'])
            ->filter(fn (SorteoAudit $auditoria): bool => isset($auditoria->snapshot_data['random_index_selected']))
            ->values();

        if ($auditorias->isEmpty()) {
            return [];
        }

        $lugares = self::lugaresEnLaListaOriginal($auditorias);
        $rango = $instancia->sorteo->esPoceada() ? self::rangoDeIds($instancia, $auditorias, $lugares) : null;

        return $auditorias->mapWithKeys(fn (SorteoAudit $auditoria, int $orden): array => [
            $auditoria->winning_carton_number => [
                'posicion' => $auditoria->snapshot_data['random_index_selected'] + 1,
                'participantes' => $auditoria->participants_pool_size,
                'lista' => $rango === null ? null : ['id' => $rango['desde'] + $lugares[$orden], ...$rango],
            ],
        ])->all();
    }

    /**
     * Lugar de cada ganador, desde 0, en la lista completa: el índice sorteado más los ganadores anteriores
     * que estaban antes que él.
     *
     * @param  Collection<int, SorteoAudit>  $auditorias
     * @return list<int>
     */
    private static function lugaresEnLaListaOriginal(Collection $auditorias): array
    {
        $lugares = [];

        foreach ($auditorias as $auditoria) {
            $lugar = $auditoria->snapshot_data['random_index_selected'];

            foreach (collect($lugares)->sort() as $anterior) {
                if ($anterior <= $lugar) {
                    $lugar++;
                }
            }

            $lugares[] = $lugar;
        }

        return $lugares;
    }

    /**
     * Primer y último id de la lista completa, o null si lo que queda de ella no coincide con las auditorías:
     * los ids tienen que ser corridos y faltar solo los de los ganadores.
     *
     * @param  Collection<int, SorteoAudit>  $auditorias
     * @param  list<int>  $lugares
     * @return array{desde: int, hasta: int}|null
     */
    private static function rangoDeIds(InstanciaSorteo $instancia, Collection $auditorias, array $lugares): ?array
    {
        $total = $auditorias->first()->participants_pool_size;
        $quedan = $instancia->participantesSorteo()->toBase()->selectRaw('min(id) as primero, max(id) as ultimo, count(*) as cantidad')->first();

        if ((int) $quedan->cantidad === 0 || (int) $quedan->cantidad !== $total - count($lugares)) {
            return null;
        }

        $primerLugar = 0;
        while (in_array($primerLugar, $lugares, true)) {
            $primerLugar++;
        }

        $ultimoLugar = $total - 1;
        while (in_array($ultimoLugar, $lugares, true)) {
            $ultimoLugar--;
        }

        if ((int) $quedan->ultimo - (int) $quedan->primero !== $ultimoLugar - $primerLugar) {
            return null;
        }

        $desde = (int) $quedan->primero - $primerLugar;

        return ['desde' => $desde, 'hasta' => $desde + $total - 1];
    }
}
