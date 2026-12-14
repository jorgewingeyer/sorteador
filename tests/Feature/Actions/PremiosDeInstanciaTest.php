<?php

use App\Actions\Instancia\AddPremioToInstancia;
use App\Actions\Instancia\RemovePremioFromInstancia;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Http\Resources\InstanciaSorteoResource;
use App\Models\Ganador;
use App\Models\PremioInstancia;
use App\Models\RegistroAccion;
use App\Models\User;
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

it('finishes an instance with winners when its last pending prize is removed, and records it', function () {
    $this->actingAs($operador = User::factory()->create());
    $caso = crearSorteo(cantidades: [1, 1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $pendiente = PremioInstancia::query()->whereDoesntHave('ganadores')->sole();

    expect(RemovePremioFromInstancia::execute($caso->instancia, $pendiente->premio_id, $pendiente->posicion))->toBeTrue()
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(RegistroAccion::sole())->toMatchArray([
            'tipo' => RegistroAccion::PREMIO_QUITADO,
            'user_id' => $operador->id,
            'instancia_sorteo_id' => $caso->instancia->id,
        ])
        ->and(RegistroAccion::sole()->detalle)->toMatchArray(['posicion' => $pendiente->posicion, 'instancia_finalizada' => true]);
});

it('keeps pending an instance without winners or with prizes left when a prize is removed', function () {
    $sinGanadores = crearSorteo(cantidades: [1]);
    $conPremios = crearSorteo(cantidades: [1, 1, 1]);
    CleanParticipantesAction::execute($conPremios->instancia->id);
    sortear($conPremios->instancia);
    $pendiente = PremioInstancia::query()->where('instancia_sorteo_id', $conPremios->instancia->id)->whereDoesntHave('ganadores')->orderBy('posicion')->first();

    expect(RemovePremioFromInstancia::execute($sinGanadores->instancia, $sinGanadores->premios[0]->premio_id, 1))->toBeFalse()
        ->and(RemovePremioFromInstancia::execute($conPremios->instancia, $pendiente->premio_id, $pendiente->posicion))->toBeFalse()
        ->and($sinGanadores->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and($conPremios->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(RegistroAccion::count())->toBe(0);
});

it('tells the operator the instance finished when its last pending prize is removed from the panel', function () {
    $this->actingAs(User::factory()->create());
    $caso = crearSorteo(cantidades: [1, 1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $pendiente = PremioInstancia::query()->whereDoesntHave('ganadores')->sole();

    $this->delete(route('instancias.premios.remove', $caso->instancia), ['premio_id' => $pendiente->premio_id, 'posicion' => $pendiente->posicion])
        ->assertSessionHas('status', fn (string $mensaje): bool => str_contains($mensaje, 'finaliz'));
});
