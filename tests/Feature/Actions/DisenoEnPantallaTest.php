<?php

use App\Actions\Pantalla\DisenoEnPantalla;
use App\Enums\DisenoPantalla;
use App\Models\AjustesPantalla;

it('names every design for the panel', function () {
    expect(DisenoPantalla::opciones())->toBe([
        ['value' => 'clasico', 'label' => 'Clásico'],
        ['value' => 'urna', 'label' => 'Urna de sorteo'],
        ['value' => 'bolillero', 'label' => 'Bolillero clásico'],
        ['value' => 'maquina-de-aire', 'label' => 'Máquina de aire'],
        ['value' => 'navidad-regalo', 'label' => 'Navidad · Regalo sorpresa'],
        ['value' => 'navidad-esferas', 'label' => 'Navidad · Esferas del árbol'],
        ['value' => 'navidad-luces', 'label' => 'Navidad · Árbol de luces'],
        ['value' => 'anio-nuevo', 'label' => 'Año Nuevo · Reloj y fuegos artificiales'],
    ]);
});

it('reads the defaults without saving them', function () {
    $ajustes = AjustesPantalla::actuales();

    expect($ajustes->diseno)->toBe(DisenoPantalla::Clasico)
        ->and($ajustes->sonido)->toBeTrue()
        ->and(AjustesPantalla::count())->toBe(0);
});

it('shows the classic design when nothing was chosen', function () {
    expect(DisenoEnPantalla::execute(null))->toBe(DisenoPantalla::Clasico)
        ->and(DisenoEnPantalla::execute(crearSorteo()->sorteo))->toBe(DisenoPantalla::Clasico);
});

it('shows the general design when the sorteo has none', function () {
    AjustesPantalla::factory()->create(['diseno' => DisenoPantalla::NavidadEsferas]);

    expect(DisenoEnPantalla::execute(crearSorteo()->sorteo))->toBe(DisenoPantalla::NavidadEsferas);
});

it('shows the sorteo design over the general one', function () {
    AjustesPantalla::factory()->create(['diseno' => DisenoPantalla::NavidadEsferas]);
    $sorteo = crearSorteo()->sorteo;
    $sorteo->update(['diseno' => DisenoPantalla::NavidadRegalo]);

    expect(DisenoEnPantalla::execute($sorteo->fresh()))->toBe(DisenoPantalla::NavidadRegalo);
});
