<?php

use App\Actions\Instancia\AvanceDePremios;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('announces exactly the prize that will be drawn, until there are none left', function () {
    $caso = crearSorteo(cantidades: [1, 2, 1], cartones: ['1001', '1002', '1003', '1004', '1005']);
    CleanParticipantesAction::execute($caso->instancia->id);

    foreach (range(1, 4) as $_) {
        $anunciado = AvanceDePremios::execute($caso->instancia->fresh())['actual'];
        $sorteado = sortear($caso->instancia);

        expect($anunciado['posicion'])->toBe($sorteado['posicion_sorteo'])
            ->and($anunciado['nombre'])->toBe($sorteado['premio']);
    }

    $avance = AvanceDePremios::execute($caso->instancia->fresh());

    expect($avance['actual'])->toBeNull()
        ->and($avance['siguiente'])->toBeNull()
        ->and($avance['sorteados'])->toBe(4)
        ->and($avance['total'])->toBe(4);
});

it('tells how many are left and which prize comes next', function () {
    $caso = crearSorteo(cantidades: [1, 3]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);

    expect(AvanceDePremios::execute($caso->instancia->fresh()))->toMatchArray([
        'actual' => ['posicion' => 2, 'nombre' => 'Premio 2', 'quedan' => 2, 'cantidad' => 3],
        'siguiente' => ['posicion' => 1, 'nombre' => 'Premio 1'],
        'sorteados' => 1,
        'total' => 4,
    ]);
});

it('counts a shared carton as one prize', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002']);
    Inscripto::create(['sorteo_id' => $caso->sorteo->id, 'import_log_id' => $caso->import->id, 'dni' => 'otro', 'full_name' => 'Otro titular', 'carton_number' => '1001']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(0);
    sortear($caso->instancia);

    $avance = AvanceDePremios::execute($caso->instancia->fresh());

    expect($avance['sorteados'])->toBe(1)
        ->and($avance['premios'][0]['sorteados'])->toBe(1);
});

it('lists the prizes by position with what was drawn of each one', function () {
    $caso = crearSorteo(cantidades: [1, 3]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);

    expect(AvanceDePremios::execute($caso->instancia->fresh())['premios'])->toBe([
        ['premio_id' => $caso->premios[0]->premio_id, 'posicion' => 1, 'nombre' => 'Premio 1', 'descripcion' => null, 'cantidad' => 1, 'sorteados' => 0],
        ['premio_id' => $caso->premios[1]->premio_id, 'posicion' => 2, 'nombre' => 'Premio 2', 'descripcion' => null, 'cantidad' => 3, 'sorteados' => 1],
    ]);
});

it('works without prizes', function () {
    $caso = crearSorteo(cantidades: []);

    expect(AvanceDePremios::execute($caso->instancia))->toBe(['premios' => [], 'actual' => null, 'siguiente' => null, 'sorteados' => 0, 'total' => 0]);
});

it('sends the progress and what is missing to the instance page, the newest winner first', function () {
    $caso = crearSorteo(cantidades: [1, 2], cartones: ['1001', '1002', '1003']);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $ultimo = sortear($caso->instancia)['carton_number'];

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.show', $caso->instancia))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sorteo/instancia')
            ->where('avance.actual.nombre', 'Premio 1')
            ->where('avance.sorteados', 2)
            ->where('paso', 'lista')
            ->where('ganadores.0.carton_number', $ultimo));
});

it('counts as two prizes two cartones that only differ in their leading zeros', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['01001', '1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    $premio = $caso->premios[0];

    foreach (['01001', '1001'] as $carton) {
        Ganador::create([
            'instancia_sorteo_id' => $caso->instancia->id,
            'inscripto_id' => Inscripto::where('carton_number', $carton)->value('id'),
            'carton_number' => $carton,
            'premio_instancia_id' => $premio->id,
            'winning_position' => 1,
        ]);
    }

    $avance = AvanceDePremios::execute($caso->instancia->fresh());

    expect($avance['sorteados'])->toBe(2)
        ->and($avance['actual'])->toBeNull()
        ->and($avance['premios'][0]['sorteados'])->toBe(2);
});
