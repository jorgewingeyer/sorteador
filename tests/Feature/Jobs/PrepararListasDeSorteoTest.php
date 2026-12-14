<?php

use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\Queue;

it('does not queue the same preparation twice while one is waiting', function () {
    Queue::fake();

    PrepararListasDeSorteo::dispatch(1);
    PrepararListasDeSorteo::dispatch(1);
    PrepararListasDeSorteo::dispatch(1, 7);
    PrepararListasDeSorteo::dispatch(1, 7);
    PrepararListasDeSorteo::dispatch(2);

    Queue::assertPushed(PrepararListasDeSorteo::class, 3);
});

it('retries a failed preparation before giving up', function () {
    $trabajo = new PrepararListasDeSorteo(1);

    expect($trabajo->tries)->toBe(3)
        ->and($trabajo->backoff)->toBe([10, 60])
        ->and($trabajo->timeout)->toBeGreaterThan(0)
        ->and($trabajo->uniqueFor)->toBeGreaterThan($trabajo->timeout);
});

it('shows the error and the retry button on the Poceada lists it could not prepare', function () {
    $sorteo = sorteoPoceada();
    $esperando = diariaPoceada($sorteo, '2026-12-21');
    $armada = diariaPoceada($sorteo, '2026-12-22');
    $armada->update(['lista_armada_en' => now()]);
    $finalizada = diariaPoceada($sorteo, '2026-12-23');
    InstanciaSorteo::query()->whereKey($finalizada->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);
    $final->update(['lista_armada_en' => now(), 'lista_fechas_de_venta' => null]);
    $conOtroError = diariaPoceada($sorteo, '2026-12-24');
    $conOtroError->update(['lista_error' => 'Otro motivo']);

    (new PrepararListasDeSorteo($sorteo->id))->failed(new RuntimeException('Worker caído'));

    $mensaje = ArmarListaPoceada::LISTA_FALLIDA.' '.ArmarListaPoceada::REINTENTAR;

    expect($esperando->refresh()->lista_error)->toBe($mensaje)
        ->and($final->refresh()->lista_error)->toBe($mensaje)
        ->and($armada->refresh()->lista_error)->toBeNull()
        ->and($finalizada->refresh()->lista_error)->toBeNull()
        ->and($conOtroError->refresh()->lista_error)->toBe('Otro motivo');
});

it('marks only the requested instance when the preparation of one instance fails', function () {
    $sorteo = sorteoPoceada();
    $pedida = diariaPoceada($sorteo, '2026-12-21');
    $otra = diariaPoceada($sorteo, '2026-12-22');

    (new PrepararListasDeSorteo($sorteo->id, $pedida->id))->failed(null);

    expect($pedida->refresh()->lista_error)->not->toBeNull()
        ->and($otra->refresh()->lista_error)->toBeNull();
});

it('leaves the padron instances alone when a preparation fails', function () {
    $caso = crearSorteo();

    (new PrepararListasDeSorteo($caso->sorteo->id))->failed(null);

    expect($caso->instancia->refresh()->lista_error)->toBeNull();
});
