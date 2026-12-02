<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Models\Ganador;
use App\Models\User;

beforeEach(function () {
    $this->caso = crearSorteo();
    CleanParticipantesAction::execute($this->caso->instancia->id);
});

it('does not let a guest run the sorteo', function () {
    $this->postJson(route('api.sorteo.realizar'), ['instancia_sorteo_id' => $this->caso->instancia->id])
        ->assertUnauthorized();

    expect(Ganador::count())->toBe(0);
});

it('lets an authenticated user run the sorteo and records who did it', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('api.sorteo.realizar'), ['instancia_sorteo_id' => $this->caso->instancia->id])
        ->assertOk()
        ->assertJson(['status' => 'success', 'total_ganadores' => 1]);

    expect(Ganador::sole()->user_id)->toBe($user->id);
});
