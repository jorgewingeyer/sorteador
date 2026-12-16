<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('asks for a session to open the screen', function () {
    auth()->logout();

    $this->get(route('pantalla.en-vivo'))->assertRedirect(route('login'));
});

it('gives the screen the design, the sound and the length of the longest carton', function () {
    $caso = crearSorteo(cartones: ['7', '00042', '1234']);
    CleanParticipantesAction::execute($caso->instancia->id);

    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('welcome/welcome')
        ->where('diseno', 'clasico')
        ->where('sonido', true)
        ->where('cifras', 5));
});

it('counts the digits from the padrón when the list is empty', function () {
    crearSorteo(cartones: ['482130957316028453', '1']);

    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page->where('cifras', 18));
});

it('uses five digits when there is nothing to count', function () {
    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('cifras', 5)
        ->where('diseno', 'clasico'));
});

it('prepares 18 digits for a Poceada sorteo without looking at the list', function () {
    sorteoPoceada();

    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page->where('cifras', 18));
});

it('gives the screen the modalidad of the sorteo', function () {
    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page->where('modalidad', 'padron'));

    sorteoPoceada();

    $this->get(route('pantalla.en-vivo'))->assertInertia(fn (AssertableInertia $page) => $page->where('modalidad', 'poceada'));
});
