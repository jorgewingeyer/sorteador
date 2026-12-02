<?php

use App\Actions\Instancia\AddPremioToInstancia;
use App\Actions\Instancia\RemovePremioFromInstancia;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Http\Resources\InstanciaSorteoResource;
use App\Models\Ganador;
use App\Models\PremioInstancia;
use Illuminate\Validation\ValidationException;

it('does not remove a prize that was already drawn', function () {
    $caso = crearSorteo(cantidades: [1, 1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $sorteado = Ganador::sole()->premioInstancia;

    expect(fn () => RemovePremioFromInstancia::execute($caso->instancia, $sorteado->premio_id, $sorteado->posicion))
        ->toThrow(ValidationException::class, 'ya fue sorteado');

    expect(Ganador::count())->toBe(1)
        ->and(PremioInstancia::count())->toBe(2);
});

it('removes a prize that was not drawn', function () {
    $caso = crearSorteo(cantidades: [1, 1]);

    RemovePremioFromInstancia::execute($caso->instancia, $caso->premios[0]->premio_id, 1);

    expect(PremioInstancia::sole()->posicion)->toBe(2);
});

it('does not change the prizes of a finished instance', function () {
    $caso = crearSorteo(cantidades: [1]);
    $premioId = $caso->premios[0]->premio_id;
    $caso->instancia->update(['estado' => InstanciaStatus::Finalizada]);

    expect(fn () => AddPremioToInstancia::execute($caso->instancia, $premioId, 2))
        ->toThrow(ValidationException::class, 'finaliz')
        ->and(fn () => RemovePremioFromInstancia::execute($caso->instancia, $premioId, 1))
        ->toThrow(ValidationException::class, 'finaliz');

    expect(PremioInstancia::count())->toBe(1);
});

it('lists the same prize in two positions with its own position and quantity', function () {
    $caso = crearSorteo(cantidades: [3]);
    PremioInstancia::create([
        'instancia_sorteo_id' => $caso->instancia->id,
        'premio_id' => $caso->premios[0]->premio_id,
        'posicion' => 2,
        'cantidad' => 5,
    ]);

    $recurso = (new InstanciaSorteoResource($caso->instancia->load('premiosInstancia.premio')))->response()->getData(true);

    expect(collect($recurso['data']['premios'])->map(fn (array $premio) => [$premio['id'], $premio['nombre'], $premio['posicion'], $premio['cantidad']])->all())
        ->toBe([
            [$caso->premios[0]->premio_id, 'Premio 1', 1, 3],
            [$caso->premios[0]->premio_id, 'Premio 1', 2, 5],
        ]);
});
