<?php

use App\Actions\Sorteo\StoreSorteo;
use App\Models\Sorteo;
use Inertia\Testing\AssertableInertia;

it('does not replace the active sorteo when creating a new one', function () {
    $primero = StoreSorteo::execute(['nombre' => 'Primero', 'instancias_por_sorteo' => 1]);
    $segundo = StoreSorteo::execute(['nombre' => 'Segundo', 'instancias_por_sorteo' => 1]);

    expect($primero->refresh()->is_active)->toBeTrue()
        ->and($segundo->refresh()->is_active)->toBeFalse();
});

it('shows the newest sorteo when old data has several active ones', function () {
    $viejo = Sorteo::create(['nombre' => 'Viejo', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    Sorteo::create(['nombre' => 'Nuevo', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    $viejo->update(['descripcion' => 'tocado después']);

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sorteoNombre', 'Nuevo'));
});
