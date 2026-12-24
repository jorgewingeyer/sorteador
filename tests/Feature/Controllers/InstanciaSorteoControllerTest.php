<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\ParticipanteSorteo;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->caso = crearSorteo(cantidades: [2]);
    $this->instancia = $this->caso->instancia;
});

it('corrects the name and the date of an instance', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('instancias.update', $this->instancia), [
            'nombre' => 'Nombre corregido',
            'fecha_ejecucion' => '2026-12-24T21:30',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($this->instancia->refresh()->nombre)->toBe('Nombre corregido')
        ->and($this->instancia->fecha_ejecucion->format('d/m/Y H:i'))->toBe('24/12/2026 21:30');
});

it('does not let a guest edit an instance', function () {
    $this->patch(route('instancias.update', $this->instancia), ['nombre' => 'X', 'fecha_ejecucion' => '2026-12-24T21:30'])
        ->assertRedirect(route('login'));

    expect($this->instancia->refresh()->nombre)->toBe('Instancia 1');
});

it('keeps the list, the winners and the state when editing an instance in progress', function () {
    CleanParticipantesAction::execute($this->instancia->id);
    sortear($this->instancia);
    $antes = $this->instancia->refresh();
    $participantes = ParticipanteSorteo::count();

    $this->actingAs(User::factory()->create())
        ->patch(route('instancias.update', $this->instancia), ['nombre' => 'Otro', 'fecha_ejecucion' => now()->format('Y-m-d\TH:i')])
        ->assertSessionHasNoErrors();

    expect($this->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and($this->instancia->import_log_id)->toBe($antes->import_log_id)
        ->and($this->instancia->sorteo_id)->toBe($antes->sorteo_id)
        ->and(ParticipanteSorteo::count())->toBe($participantes)
        ->and(Ganador::count())->toBe(1);
});

it('does not edit a finished instance', function () {
    $this->instancia->update(['estado' => InstanciaStatus::Finalizada]);

    $this->actingAs(User::factory()->create())
        ->patch(route('instancias.update', $this->instancia), ['nombre' => 'Otro', 'fecha_ejecucion' => '2026-12-24T21:30'])
        ->assertSessionHasErrors('error');

    expect($this->instancia->refresh()->nombre)->toBe('Instancia 1');
});

it('explains what is wrong in the form', function (string $metodo, array $datos, string $campo, string $mensaje) {
    $url = $metodo === 'patch'
        ? route('instancias.update', $this->instancia)
        : route('sorteo.instancias.store', $this->caso->sorteo);

    $this->actingAs(User::factory()->create())->{$metodo}($url, $datos)->assertSessionHasErrors([$campo => $mensaje]);

    expect($this->instancia->refresh()->nombre)->toBe('Instancia 1');
})->with(['patch', 'post'])->with([
    'sin nombre' => [['nombre' => '', 'fecha_ejecucion' => '2026-12-24T21:30'], 'nombre', 'El nombre es requerido.'],
    'nombre largo' => [['nombre' => str_repeat('a', 256), 'fecha_ejecucion' => '2026-12-24T21:30'], 'nombre', 'El nombre no puede tener más de 255 caracteres.'],
    'sin fecha' => [['nombre' => 'X', 'fecha_ejecucion' => ''], 'fecha_ejecucion', 'Elige la fecha y la hora de ejecución.'],
    'fecha inválida' => [['nombre' => 'X', 'fecha_ejecucion' => '2026-02-31T21:30'], 'fecha_ejecucion', 'La fecha y la hora no son válidas.'],
]);

it('allows drawing again after correcting a date set in the future', function () {
    CleanParticipantesAction::execute($this->instancia->id);
    $this->instancia->update(['fecha_ejecucion' => now()->addMonth()]);
    expect(fn () => sortear($this->instancia))->toThrow(Exception::class, 'programada');

    $this->actingAs(User::factory()->create())
        ->patch(route('instancias.update', $this->instancia), ['nombre' => 'Instancia 1', 'fecha_ejecucion' => now()->format('Y-m-d\TH:i')]);

    sortear($this->instancia);
    expect(Ganador::count())->toBe(1);
});

it('leaves a trace of who changed the instance', function () {
    $user = User::factory()->create();
    Log::spy();

    $this->actingAs($user)
        ->patch(route('instancias.update', $this->instancia), ['nombre' => 'Corregida', 'fecha_ejecucion' => '2026-12-24T21:30']);

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $datos = []): bool => ($datos['user_id'] ?? null) === $user->id
        && $datos['antes']['nombre'] === 'Instancia 1'
        && $datos['despues'] === ['nombre' => 'Corregida', 'fecha_ejecucion' => '24/12/2026 21:30'])->once();
});

it('gives the page the date in the format of the form', function () {
    $this->instancia->update(['fecha_ejecucion' => '2026-12-24 21:30:00']);

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.show', $this->instancia))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancia.fecha_ejecucion', '24/12/2026 21:30')
            ->where('instancia.fecha_ejecucion_input', '2026-12-24T21:30'));
});

it('gives the panel the point of sale of a ticket winner and no personal data', function () {
    $ganador = ganadorPoceada();

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.show', $ganador->instancia_sorteo_id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ganadores.0.ticket_poceada.punto_venta', 'Zona 1 · Agencia 002 · Subagencia 04')
            ->where('ganadores.0.inscripto', null));
});

it('gives the panel where each winner came from', function () {
    $diaria = diariaPoceada(sorteoPoceada(), '2026-12-21');
    cargaPoceada($diaria->sorteo, ['2026-12-21' => ['000000000000000002', '000000000000000001']]);
    ArmarListaPoceada::execute($diaria->id);
    $id = ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->max('id');
    fijarIndiceSorteado(1);
    sortear($diaria);

    $this->actingAs(User::factory()->create())
        ->get(route('instancias.show', $diaria))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ganadores.0.datos_del_sorteo', ['posicion' => 2, 'participantes' => 2, 'lista' => ['id' => $id, 'desde' => $id - 1, 'hasta' => $id]])
            ->where('ganadores.0.ticket_poceada.linea', 1)
            ->where('ganadores.0.ticket_poceada.import_log.file_name', 'AQP.txt')
            ->missing('ganadores.0.ticket_poceada.import_log.sha256'));
});
