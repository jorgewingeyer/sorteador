<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\DatosDelSorteo;
use App\Actions\Sorteo\ResetearGanadores;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use Illuminate\Support\Facades\Queue;

/**
 * Diaria con seis tickets y la lista armada, después de otra lista, para que sus ids no empiecen en 1.
 *
 * @param  array<int, int>  $cantidades
 */
function diariaConLista(array $cantidades): InstanciaSorteo
{
    $sorteo = sorteoPoceada();
    $tickets = fn (int $desde): array => array_map(fn (int $n): string => sprintf('%018d', $n), range($desde, $desde + 5));
    cargaPoceada($sorteo, ['2026-12-21' => $tickets(1), '2026-12-22' => $tickets(11)]);
    ArmarListaPoceada::execute(diariaPoceada($sorteo, '2026-12-21')->id);
    $diaria = diariaPoceada($sorteo, '2026-12-22', $cantidades);
    ArmarListaPoceada::execute($diaria->id);

    return $diaria->refresh();
}

it('gives the id each winner had in the list, its range and the position drawn', function (array $indices) {
    $diaria = diariaConLista([count($indices)]);
    $ids = ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->pluck('id', 'carton_number');
    $esperado = [];

    foreach ($indices as $orden => $indice) {
        fijarIndiceSorteado($indice);
        $carton = sortear($diaria)['carton_number'];
        $esperado[$carton] = [
            'posicion' => $indice + 1,
            'participantes' => 6 - $orden,
            'lista' => ['id' => $ids[$carton], 'desde' => $ids->min(), 'hasta' => $ids->max()],
        ];
    }

    expect($ids->min())->toBeGreaterThan(1)
        ->and(DatosDelSorteo::execute($diaria->refresh()))->toBe($esperado);
})->with([
    'uno del medio' => [[2]],
    'el primero' => [[0]],
    'el último' => [[5]],
    'los primeros, seguidos' => [[0, 0, 0]],
    'los últimos, seguidos' => [[5, 4, 3]],
    'mezclados' => [[3, 1, 3, 0]],
]);

it('omits the ids when the list no longer matches the audits', function () {
    $diaria = diariaConLista([1]);
    fijarIndiceSorteado(2);
    $carton = sortear($diaria)['carton_number'];
    ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->orderBy('id')->first()->delete();

    expect(DatosDelSorteo::execute($diaria->refresh()))->toBe([$carton => ['posicion' => 3, 'participantes' => 6, 'lista' => null]]);
});

it('gives only the position in a padron draw', function () {
    $instancia = crearSorteo()->instancia;
    CleanParticipantesAction::execute($instancia->id);
    fijarIndiceSorteado(1);
    $carton = sortear($instancia)['carton_number'];

    expect(DatosDelSorteo::execute($instancia->refresh()))->toBe([(int) $carton => ['posicion' => 2, 'participantes' => 3, 'lista' => null]]);
});

it('ignores the draws annulled by a reset', function () {
    Queue::fake();
    $diaria = diariaConLista([1]);
    sortear($diaria);
    ResetearGanadores::execute($diaria->sorteo_id, 'Prueba');

    expect(DatosDelSorteo::execute($diaria->refresh()))->toBe([]);
});
