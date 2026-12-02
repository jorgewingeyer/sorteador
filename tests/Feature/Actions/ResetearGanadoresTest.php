<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\ParticipanteSorteo;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->caso = crearSorteo();
    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);
});

it('reopens the instance so it can be drawn again', function () {
    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => $this->caso->sorteo->id])
        ->assertOk()
        ->assertJson(['ganadores_reseteados' => 1]);

    expect(Ganador::count())->toBe(0)
        ->and($this->caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(ParticipanteSorteo::count())->toBe(0);

    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);

    expect(Ganador::count())->toBe(1);
});

it('keeps the winners when a prize was already delivered', function () {
    EntregaPremio::create(['ganador_id' => Ganador::sole()->id]);

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => $this->caso->sorteo->id])
        ->assertBadRequest()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'entregados'));

    expect(Ganador::count())->toBe(1)
        ->and(EntregaPremio::count())->toBe(1)
        ->and($this->caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('does not touch other sorteos', function () {
    $otro = crearSorteo();
    CleanParticipantesAction::execute($otro->instancia->id);
    sortear($otro->instancia);

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => $this->caso->sorteo->id])->assertOk();

    expect(Ganador::sole()->instancia_sorteo_id)->toBe($otro->instancia->id)
        ->and($otro->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('rejects an invalid sorteo instead of resetting everything', function (array $datos) {
    $this->postJson(route('sorteo.resetear'), $datos)->assertUnprocessable();

    expect(Ganador::count())->toBe(1);
})->with([
    'cero' => [['sorteo_id' => 0]],
    'inexistente' => [['sorteo_id' => 999]],
    'texto' => [['sorteo_id' => 'todos']],
    'sin sorteo_id' => [[]],
]);

it('resets every sorteo only when asked explicitly', function () {
    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => null])->assertOk();

    expect(Ganador::count())->toBe(0);
});
