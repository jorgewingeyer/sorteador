<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\InstanciaStatus;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\ParticipanteSorteo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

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

it('reopens a Poceada daily and rebuilds its list from the confirmed tickets', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001', '000000000000000002', '000000000000000003']]);
    $carga->update(['resumen' => ['por_fecha' => ['2026-12-21' => 3]], 'sha256' => hash('sha256', 'carga')]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    sortear($diaria);
    expect($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => $sorteo->id])->assertOk();

    expect(Ganador::where('instancia_sorteo_id', $diaria->id)->count())->toBe(0)
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and($diaria->lista_armada_en)->not->toBeNull()
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->count())->toBe(3);
});

it('clears the list error of the Poceada instances it reopens', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_error' => 'No se pudo preparar la lista.']);

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => $sorteo->id])->assertOk();

    expect($diaria->refresh()->lista_error)->toBeNull();
});
