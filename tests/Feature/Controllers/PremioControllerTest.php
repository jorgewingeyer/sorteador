<?php

use App\Models\Premio;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists the sorteos where each prize is assigned', function () {
    $caso = crearSorteo(cantidades: [1]);
    Premio::create(['nombre' => 'Sin asignar']);

    $this->get(route('premios'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('premios/premios')
        ->where('premios.data', function ($premios) use ($caso) {
            $porNombre = collect($premios)->keyBy('nombre');

            return $porNombre['Premio 1']['sorteos'] === [[
                'id' => $caso->premios[0]->id,
                'sorteo_id' => $caso->sorteo->id,
                'nombre' => 'Sorteo Test',
                'instancia_id' => $caso->instancia->id,
                'instancia' => 'Instancia 1',
                'posicion' => 1,
            ]] && $porNombre['Sin asignar']['sorteos'] === [];
        }));
});

it('paginates the prizes', function () {
    foreach (range(1, 20) as $numero) {
        Premio::create(['nombre' => "Premio {$numero}"]);
    }

    $this->get(route('premios', ['page' => 2]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('premios.data', 5)
        ->where('premios.meta.current_page', 2)
        ->where('premios.meta.last_page', 2));
});
