<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Models\Ganador;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->caso = crearSorteo(cantidades: [3], cartones: ['1001', '1002', '1003', '1004', '1005']);
    CleanParticipantesAction::execute($this->caso->instancia->id);
    $this->user = User::factory()->create();
});

/**
 * Pide turno para sortear la instancia y devuelve la respuesta.
 */
function pedirTurno(int $instanciaId): TestResponse
{
    return test()->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => $instanciaId]);
}

function realizarSorteo(int $instanciaId, ?string $turno): TestResponse
{
    return test()->postJson(route('api.sorteo.realizar'), ['instancia_sorteo_id' => $instanciaId, 'turno' => $turno]);
}

it('does not let a guest take a turn or run the sorteo', function () {
    pedirTurno($this->caso->instancia->id)->assertUnauthorized();
    realizarSorteo($this->caso->instancia->id, 'cualquiera')->assertUnauthorized();

    expect(Ganador::count())->toBe(0);
});

it('lets an authenticated user run the sorteo and records who did it', function () {
    $this->actingAs($this->user);
    $turno = pedirTurno($this->caso->instancia->id)->assertOk()->json('turno');

    realizarSorteo($this->caso->instancia->id, $turno)
        ->assertOk()
        ->assertJson(['status' => 'success', 'total_ganadores' => 1, 'modalidad' => 'padron', 'punto_venta' => null]);

    expect(Ganador::sole()->user_id)->toBe($this->user->id);
});

it('blocks another turn while a sorteo is in progress, even for another user', function () {
    $this->actingAs($this->user);
    pedirTurno($this->caso->instancia->id)->assertOk();

    $this->actingAs(User::factory()->create());
    pedirTurno($this->caso->instancia->id)
        ->assertConflict()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, 'en curso'));
});

it('does not draw without the current turn', function (?string $turno, int $estado) {
    $this->actingAs($this->user);
    pedirTurno($this->caso->instancia->id)->assertOk();

    realizarSorteo($this->caso->instancia->id, $turno)->assertStatus($estado);

    expect(Ganador::count())->toBe(0);
})->with([
    'sin turno' => [null, 422],
    'turno ajeno' => ['inventado', 409],
]);

it('draws only once per turn', function () {
    $this->actingAs($this->user);
    $turno = pedirTurno($this->caso->instancia->id)->json('turno');

    realizarSorteo($this->caso->instancia->id, $turno)->assertOk();
    realizarSorteo($this->caso->instancia->id, $turno)->assertConflict();

    expect(Ganador::count())->toBe(1);
});

it('keeps the sorteo blocked after drawing until the result was shown', function () {
    $this->actingAs($this->user);
    $respuesta = pedirTurno($this->caso->instancia->id);
    realizarSorteo($this->caso->instancia->id, $respuesta->json('turno'))->assertOk();

    pedirTurno($this->caso->instancia->id)->assertConflict();

    $this->travel($respuesta->json('segundos') + 1)->seconds();

    $turno = pedirTurno($this->caso->instancia->id)->assertOk()->json('turno');
    realizarSorteo($this->caso->instancia->id, $turno)->assertOk();
    expect(Ganador::count())->toBe(2);
});

it('does not draw with an expired turn', function () {
    $this->actingAs($this->user);
    $respuesta = pedirTurno($this->caso->instancia->id);

    $this->travel($respuesta->json('segundos') + 1)->seconds();

    realizarSorteo($this->caso->instancia->id, $respuesta->json('turno'))->assertConflict();
    expect(Ganador::count())->toBe(0);
});

it('releases the turn when the draw is rejected', function () {
    $this->actingAs($this->user);
    $turno = pedirTurno($this->caso->instancia->id)->json('turno');
    $this->caso->sorteo->update(['is_active' => false]);

    realizarSorteo($this->caso->instancia->id, $turno)->assertUnprocessable();

    $this->caso->sorteo->update(['is_active' => true]);
    pedirTurno($this->caso->instancia->id)->assertOk();
});

it('does not block other sorteos', function () {
    $this->actingAs($this->user);
    $otro = crearSorteo();
    CleanParticipantesAction::execute($otro->instancia->id);

    pedirTurno($this->caso->instancia->id)->assertOk();
    pedirTurno($otro->instancia->id)->assertOk();
});

it('does not accept the turn of another instance', function () {
    $this->actingAs($this->user);
    $otro = crearSorteo();
    CleanParticipantesAction::execute($otro->instancia->id);
    $turno = pedirTurno($this->caso->instancia->id)->json('turno');

    realizarSorteo($otro->instancia->id, $turno)->assertConflict();

    expect(Ganador::count())->toBe(0);
});

it('rejects an instance that does not exist', function () {
    $this->actingAs($this->user);

    pedirTurno(999)->assertUnprocessable();
});

it('has a single way to run a sorteo', function () {
    expect(Route::has('instancias.execute'))->toBeFalse();
});

it('tells the screen that draws the ticket wording and the point of sale', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000777']]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    $this->actingAs($this->user);
    $turno = pedirTurno($diaria->id)->assertOk()->json('turno');

    realizarSorteo($diaria->id, $turno)
        ->assertOk()
        ->assertJson([
            'carton_number' => '000000000000000777',
            'modalidad' => 'poceada',
            'punto_venta' => 'Zona 1 · Agencia 002 · Subagencia 04',
        ]);
});

it('keeps the turn while a slow draw runs past the countdown', function () {
    $this->actingAs($this->user);
    $respuesta = pedirTurno($this->caso->instancia->id);
    $turno = $respuesta->json('turno');

    expect(TurnoDeSorteo::usar($this->caso->instancia, $turno))->toBeTrue();

    // Mientras el sorteo se realiza, aunque pase la cuenta regresiva, nadie más puede tomar el turno
    $this->travel($respuesta->json('segundos') + 30)->seconds();

    expect(TurnoDeSorteo::enCurso($this->caso->sorteo->id))->toBeTrue();

    $this->actingAs(User::factory()->create());
    pedirTurno($this->caso->instancia->id)->assertConflict();

    $this->travel(TurnoDeSorteo::SEGUNDOS_DE_EJECUCION)->seconds();

    expect(TurnoDeSorteo::enCurso($this->caso->sorteo->id))->toBeFalse();
});

it('frees the sorteo a few seconds after the result, not when the countdown would have ended', function () {
    $this->actingAs($this->user);
    $respuesta = pedirTurno($this->caso->instancia->id);
    $this->travel($respuesta->json('segundos') - 1)->seconds();

    realizarSorteo($this->caso->instancia->id, $respuesta->json('turno'))->assertOk();

    $this->travel(TurnoDeSorteo::SEGUNDOS_DE_PRESENTACION - 1)->seconds();
    pedirTurno($this->caso->instancia->id)->assertConflict();

    $this->travel(2)->seconds();
    pedirTurno($this->caso->instancia->id)->assertOk();
});

it('does not extend a turn that another draw took after it expired', function () {
    $this->actingAs($this->user);
    $viejo = pedirTurno($this->caso->instancia->id)->json('turno');
    $this->travel(TurnoDeSorteo::SEGUNDOS + 1)->seconds();
    $nuevo = pedirTurno($this->caso->instancia->id)->assertOk()->json('turno');

    TurnoDeSorteo::terminar($this->caso->instancia, $viejo);

    expect(TurnoDeSorteo::usar($this->caso->instancia, $nuevo))->toBeTrue();
});
