<?php

use App\Actions\Instancia\CerrarInstancia;
use App\Actions\Instancia\SiguientePaso;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Enums\InstanciaStatus;
use App\Enums\PasoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

function pasoDe(InstanciaSorteo $instancia): PasoInstancia
{
    $sorteo = Sorteo::findOrFail($instancia->sorteo_id);

    return SiguientePaso::execute($instancia->fresh(), $sorteo, $sorteo->ultimoImport);
}

/**
 * Instancia de padrón con más premios que cartones, ya sorteada hasta agotar los cartones.
 */
function instanciaSinCartonesParaSortear(): object
{
    $caso = crearSorteo(cantidades: [1, 2], cartones: ['1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    sortear($caso->instancia);

    return $caso;
}

beforeEach(function () {
    $this->operador = User::factory()->create();
    $this->actingAs($this->operador);
});

it('closes an instance that ran out of participants and records who, why and what was left undrawn', function () {
    $caso = instanciaSinCartonesParaSortear();

    expect($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(pasoDe($caso->instancia))->toBe(PasoInstancia::PorCerrar)
        ->and(CerrarInstancia::motivo($caso->instancia, $caso->sorteo))->toBeNull();

    CerrarInstancia::execute($caso->instancia, 'Quedaron más premios que cartones');

    $registro = RegistroAccion::sole();

    expect($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and($registro->tipo)->toBe(RegistroAccion::CIERRE_DE_INSTANCIA)
        ->and($registro->user_id)->toBe($this->operador->id)
        ->and($registro->sorteo_id)->toBe($caso->sorteo->id)
        ->and($registro->instancia_sorteo_id)->toBe($caso->instancia->id)
        ->and($registro->motivo)->toBe('Quedaron más premios que cartones')
        ->and($registro->detalle['premios_sin_ganador'])->toBe([['posicion' => 1, 'premio' => 'Premio 1', 'sin_ganador' => 1]])
        ->and($registro->detalle['participantes_restantes'])->toBe(0);
});

it('refuses to close an instance that can still be drawn, has no winners or already finished', function (Closure $preparar, string $mensaje) {
    $instancia = $preparar();

    expect(fn () => CerrarInstancia::execute($instancia, 'Motivo de prueba'))->toThrow(ValidationException::class, $mensaje)
        ->and(RegistroAccion::count())->toBe(0);
})->with([
    'le quedan premios y cartones' => [function (): InstanciaSorteo {
        $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002', '1003']);
        CleanParticipantesAction::execute($caso->instancia->id);
        sortear($caso->instancia);

        return $caso->instancia;
    }, CerrarInstancia::PUEDE_SEGUIR],
    'sin ganadores' => [function (): InstanciaSorteo {
        $caso = crearSorteo(cantidades: [1], cartones: []);

        return $caso->instancia;
    }, CerrarInstancia::SIN_GANADORES],
    'ya finalizada' => [function (): InstanciaSorteo {
        $caso = crearSorteo(cantidades: [1]);
        CleanParticipantesAction::execute($caso->instancia->id);
        sortear($caso->instancia);

        return $caso->instancia;
    }, CerrarInstancia::FINALIZADA],
]);

it('closes a Poceada daily with fewer tickets than prizes and lets the final go on', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $diaria = diariaPoceada($sorteo, '2026-12-21', [2]);
    $final = finalPoceada($sorteo);
    ArmarListaPoceada::execute($diaria->id);
    sortear($diaria);

    expect(pasoDe($diaria))->toBe(PasoInstancia::PorCerrar)
        ->and(pasoDe($final))->toBe(PasoInstancia::DiariasPendientes);

    CerrarInstancia::execute($diaria, 'La diaria tuvo un solo ticket');

    expect($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id);

    ArmarListaPoceada::pendientes($sorteo->id);

    expect(pasoDe($final))->toBe(PasoInstancia::Lista);
});

it('closes an instance from the panel with a reason and shows the result', function () {
    $caso = instanciaSinCartonesParaSortear();

    $this->get(route('instancias.show', $caso->instancia))
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sePuedeCerrar', true));

    $this->post(route('instancias.cerrar', $caso->instancia), ['motivo' => 'Sin cartones'])
        ->assertRedirect()
        ->assertSessionHas('status', 'Instancia cerrada. Los premios sin sortear quedaron sin ganador.');

    expect($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    $this->get(route('instancias.show', $caso->instancia))
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sePuedeCerrar', false));
});

it('asks for a reason and shows why an instance cannot be closed', function () {
    $caso = instanciaSinCartonesParaSortear();

    $this->post(route('instancias.cerrar', $caso->instancia), ['motivo' => ''])->assertSessionHasErrors('motivo');

    TurnoDeSorteo::tomar($caso->instancia);

    $this->post(route('instancias.cerrar', $caso->instancia), ['motivo' => 'Sin cartones'])->assertSessionHasErrors('error');

    expect($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente);
});
