<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares the result the controller leaves in the session', function (string $clave, ?string $exito, ?string $error) {
    $this->actingAs(User::factory()->create())
        ->withSession([$clave => 'Mensaje de prueba.'])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', $exito)
            ->where('flash.error', $error));
})->with([
    'status' => ['status', 'Mensaje de prueba.', null],
    'success' => ['success', 'Mensaje de prueba.', null],
    'error' => ['error', null, 'Mensaje de prueba.'],
]);

it('shares no result when the last action left none', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.success', null)
            ->where('flash.error', null));
});

it('shows the success of deleting a daily on the sorteo page it goes back to', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->delete(route('instancias.destroy', $diaria))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sorteo/detalle')
            ->where('flash.success', 'Diaria eliminada correctamente.'));
});

it('shows a result only once', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria))
        ->assertRedirect(route('sorteo.show', $sorteo));

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (Assert $page) => $page->where('flash.success', 'Diaria eliminada correctamente.'));

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (Assert $page) => $page->where('flash.success', null));
});
