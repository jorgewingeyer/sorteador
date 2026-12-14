<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->caso = crearSorteo(cantidades: [1, 2]);
    $this->otra = InstanciaSorteo::create([
        'sorteo_id' => $this->caso->sorteo->id,
        'nombre' => 'Otra',
        'fecha_ejecucion' => now()->addDay(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
});

function guardarPremios(object $caso, array $instancias, array $premios): TestResponse
{
    return test()->put(route('sorteo.premios.update', $caso->sorteo), ['instancias' => $instancias, 'premios' => $premios]);
}

function premiosDe(InstanciaSorteo $instancia): array
{
    return $instancia->premiosInstancia()->with('premio')->orderBy('posicion')->get()
        ->map(fn (PremioInstancia $p): array => [$p->posicion, $p->premio->nombre, $p->cantidad])->all();
}

it('saves the same prizes in several instances, in the given order', function () {
    guardarPremios($this->caso, [$this->caso->instancia->id, $this->otra->id], [
        ['premio_id' => $this->caso->premios[1]->premio_id, 'nombre' => 'Premio 2', 'cantidad' => 1],
        ['premio_id' => $this->caso->premios[0]->premio_id, 'nombre' => 'Premio 1', 'cantidad' => 5],
    ])->assertSessionHasNoErrors()->assertRedirect(route('sorteo.show', $this->caso->sorteo));

    $esperado = [[1, 'Premio 2', 1], [2, 'Premio 1', 5]];

    expect(premiosDe($this->caso->instancia))->toBe($esperado)
        ->and(premiosDe($this->otra))->toBe($esperado);
});

it('creates a new prize once and reuses the one that already exists', function () {
    guardarPremios($this->caso, [$this->caso->instancia->id, $this->otra->id], [
        ['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1],
        ['premio_id' => null, 'nombre' => '  premio 1 ', 'cantidad' => 2],
    ])->assertSessionHasNoErrors();

    expect(Premio::where('nombre', 'Televisor')->count())->toBe(1)
        ->and(Premio::count())->toBe(3)
        ->and(premiosDe($this->otra))->toBe([[1, 'Televisor', 1], [2, 'Premio 1', 2]]);
});

it('only changes the chosen instances', function () {
    guardarPremios($this->caso, [$this->otra->id], [['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1]]);

    expect(premiosDe($this->caso->instancia))->toBe([[1, 'Premio 1', 1], [2, 'Premio 2', 2]]);
});

it('does not change anything when one of the instances already has winners', function () {
    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);

    guardarPremios($this->caso, [$this->otra->id, $this->caso->instancia->id], [['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1]])
        ->assertSessionHasErrors(['instancias' => 'Instancia 1 ya tiene ganadores: sus premios no se pueden reemplazar.']);

    expect(Ganador::count())->toBe(1)
        ->and(premiosDe($this->otra))->toBe([])
        ->and(Premio::where('nombre', 'Televisor')->exists())->toBeFalse();
});

it('does not change finished instances', function () {
    $this->otra->update(['estado' => InstanciaStatus::Finalizada]);

    guardarPremios($this->caso, [$this->otra->id], [['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1]])->assertSessionHasErrors();

    expect(premiosDe($this->otra))->toBe([]);
});

it('rejects an instance of another sorteo', function () {
    $ajeno = crearSorteo();

    guardarPremios($this->caso, [$ajeno->instancia->id], [['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1]])
        ->assertSessionHasErrors('instancias.0');

    expect(premiosDe($ajeno->instancia))->toBe([[1, 'Premio 1', 1]]);
});

it('validates the prizes', function (array $premios, string $campo) {
    guardarPremios($this->caso, [$this->otra->id], $premios)->assertSessionHasErrors($campo);

    expect(premiosDe($this->otra))->toBe([]);
})->with([
    'ninguno' => [[], 'premios'],
    'sin nombre' => [[['premio_id' => null, 'nombre' => '', 'cantidad' => 1]], 'premios.0.nombre'],
    'cantidad cero' => [[['premio_id' => null, 'nombre' => 'X', 'cantidad' => 0]], 'premios.0.cantidad'],
    'premio inexistente' => [[['premio_id' => 999, 'nombre' => 'X', 'cantidad' => 1]], 'premios.0.premio_id'],
]);

it('requires at least one instance', function () {
    guardarPremios($this->caso, [], [['premio_id' => null, 'nombre' => 'X', 'cantidad' => 1]])->assertSessionHasErrors('instancias');
});

it('leaves a trace of who changed the prizes', function () {
    Log::spy();

    guardarPremios($this->caso, [$this->caso->instancia->id], [['premio_id' => null, 'nombre' => 'Televisor', 'cantidad' => 1]]);

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto = []) => $mensaje === "Premios de la instancia {$this->caso->instancia->id} modificados"
        && $contexto['user_id'] === $this->user->id
        && $contexto['antes'] === ['1. Premio 1 x1', '2. Premio 2 x2']
        && $contexto['despues'] === ['1. Televisor x1']);
});

it('opens the editor with the instances that can change and the whole catalog', function () {
    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);

    $this->get(route('sorteo.premios.edit', $this->caso->sorteo))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sorteo/premios')
            ->has('instancias', 2)
            ->where('instancias.0.editable', false)
            ->where('instancias.0.premios.0', ['premio_id' => $this->caso->premios[0]->premio_id, 'nombre' => 'Premio 1', 'cantidad' => 1])
            ->where('instancias.1.editable', true)
            ->where('instancias.1.premios', [])
            ->has('catalogo', 2));
});
