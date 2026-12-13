<?php

use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use App\Models\Sorteo;
use Illuminate\Database\QueryException;

it('creates sorteos in padron modality by default', function () {
    $sorteo = Sorteo::create(['nombre' => 'X', 'instancias_por_sorteo' => 1]);

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($sorteo->esPoceada())->toBeFalse();
});

it('casts the poceada columns of an instance', function () {
    $sorteo = Sorteo::create(['nombre' => 'X', 'instancias_por_sorteo' => 1, 'modalidad' => ModalidadSorteo::Poceada]);
    $diaria = $sorteo->instancias()->create(['nombre' => 'Lunes', 'fecha_ejecucion' => now(), 'tipo' => TipoInstancia::Diaria, 'fecha_venta' => '2026-12-21']);

    expect($sorteo->refresh()->esPoceada())->toBeTrue()
        ->and($diaria->refresh()->tipo)->toBe(TipoInstancia::Diaria)
        ->and($diaria->fecha_venta->toDateString())->toBe('2026-12-21')
        ->and($diaria->esFinal())->toBeFalse()
        ->and($diaria->lista_armada_en)->toBeNull();
});

it('rejects two daily instances with the same sale date', function () {
    $sorteo = Sorteo::create(['nombre' => 'X', 'instancias_por_sorteo' => 2, 'modalidad' => ModalidadSorteo::Poceada]);
    $sorteo->instancias()->create(['nombre' => 'Lunes', 'fecha_ejecucion' => now(), 'tipo' => TipoInstancia::Diaria, 'fecha_venta' => '2026-12-21']);

    $sorteo->instancias()->create(['nombre' => 'Lunes bis', 'fecha_ejecucion' => now(), 'tipo' => TipoInstancia::Diaria, 'fecha_venta' => '2026-12-21']);
})->throws(QueryException::class);

it('knows a new sorteo is padron before reading it back', function () {
    $sorteo = Sorteo::create(['nombre' => 'X', 'instancias_por_sorteo' => 1]);

    expect($sorteo->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($sorteo->esPoceada())->toBeFalse();
});
