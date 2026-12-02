<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->caso = crearSorteo();
    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);

    $this->viejo = $this->caso->sorteo;
    $this->viejo->update(['nombre' => 'Viejo', 'is_active' => false]);
    $this->actual = Sorteo::create(['nombre' => 'Actual', 'instancias_por_sorteo' => 1, 'is_active' => true]);
});

function ocultar(Sorteo $sorteo, bool $oculto = true): Illuminate\Testing\TestResponse
{
    return test()->postJson(route('sorteo.toggleVisibility', $sorteo), ['is_hidden' => $oculto]);
}

it('removes a hidden sorteo from the list and keeps it in the hidden one', function () {
    ocultar($this->viejo)->assertOk()->assertJsonPath('data.is_hidden', true);

    $this->getJson(route('sorteo.list'))
        ->assertOk()
        ->assertJsonPath('data.*.nombre', ['Actual'])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('total_ocultos', 1);

    $this->getJson(route('sorteo.list', ['ocultos' => 1]))
        ->assertOk()
        ->assertJsonPath('data.*.nombre', ['Viejo'])
        ->assertJsonPath('total_ocultos', 1);

    $this->get(route('sorteo'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('listSorteos.data', 1)
            ->where('listSorteos.data.0.nombre', 'Actual'));
});

it('keeps every record of a hidden sorteo', function () {
    $antes = [Inscripto::count(), Ganador::count(), SorteoAudit::count()];

    ocultar($this->viejo)->assertOk();

    expect([Inscripto::count(), Ganador::count(), SorteoAudit::count()])->toBe($antes)
        ->and(Ganador::count())->toBe(1);

    $this->get(route('instancias.show', $this->caso->instancia))->assertOk();
});

it('shows a hidden sorteo again', function () {
    ocultar($this->viejo)->assertOk();
    ocultar($this->viejo, false)->assertOk()->assertJsonPath('data.is_hidden', false);

    $this->getJson(route('sorteo.list', ['sort' => 'nombre', 'direction' => 'asc']))
        ->assertJsonPath('data.*.nombre', ['Actual', 'Viejo'])
        ->assertJsonPath('total_ocultos', 0);
});

it('refuses to hide the sorteo on air', function () {
    ocultar($this->actual)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El sorteo está activo. Desactívelo antes de ocultarlo.');

    expect($this->actual->refresh()->hidden_at)->toBeNull();
});

it('refuses to activate a hidden sorteo and leaves the one on air untouched', function () {
    ocultar($this->viejo)->assertOk();

    $this->postJson(route('sorteo.toggleStatus', $this->viejo), ['is_active' => true])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El sorteo está oculto. Vuelva a mostrarlo antes de activarlo.');

    expect($this->viejo->refresh()->is_active)->toBeFalse()
        ->and($this->actual->refresh()->is_active)->toBeTrue();
});

it('still activates and deactivates a visible sorteo', function () {
    $this->postJson(route('sorteo.toggleStatus', $this->viejo), ['is_active' => true])->assertOk();

    expect($this->viejo->refresh()->is_active)->toBeTrue()
        ->and($this->actual->refresh()->is_active)->toBeFalse();

    $this->postJson(route('sorteo.toggleStatus', $this->viejo), ['is_active' => false])->assertOk();

    expect($this->viejo->refresh()->is_active)->toBeFalse();
});

it('leaves hidden sorteos out of the participants selectors', function () {
    ocultar($this->viejo)->assertOk();

    $this->get(route('participantes'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sorteos', 1)
            ->where('sorteos.0.nombre', 'Actual'));
});

it('keeps the opened sorteo in the selector although it is hidden', function () {
    ocultar($this->viejo)->assertOk();

    $this->get(route('participantes', ['sorteo_id' => $this->viejo->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sorteos', 2)
            ->where('sorteo.nombre', 'Viejo'));
});

it('does not reset the winners of hidden sorteos when resetting all', function () {
    ocultar($this->viejo)->assertOk();

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => null])
        ->assertOk()
        ->assertJson(['ganadores_reseteados' => 0]);

    expect(Ganador::count())->toBe(1)
        ->and($this->caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('can reset all although a hidden sorteo has delivered prizes', function () {
    EntregaPremio::create(['ganador_id' => Ganador::sole()->id]);
    ocultar($this->viejo)->assertOk();

    $this->postJson(route('sorteo.resetear'), ['sorteo_id' => null])->assertOk();

    expect(EntregaPremio::count())->toBe(1);
});

it('logs who hid the sorteo', function () {
    Log::spy();

    ocultar($this->viejo)->assertOk();

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto) => $mensaje === "Sorteo {$this->viejo->id} oculto"
        && $contexto['user_id'] === $this->user->id);
});

it('requires a valid visibility', function (array $datos) {
    $this->postJson(route('sorteo.toggleVisibility', $this->viejo), $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_hidden');
})->with([
    'sin dato' => [[]],
    'texto' => [['is_hidden' => 'quizás']],
]);

it('requires a session', function () {
    auth()->logout();

    ocultar($this->viejo)->assertUnauthorized();

    expect($this->viejo->refresh()->hidden_at)->toBeNull();
});
