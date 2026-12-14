<?php

use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
});

/**
 * Carga confirmada con los tickets dados, sin pasar por la cola (que en estas pruebas no corre).
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function cargaConfirmadaSinCola(Sorteo $sorteo, array $ticketsPorFecha): void
{
    cargaPoceada($sorteo, $ticketsPorFecha)->update(['resumen' => ['por_fecha' => array_map('count', $ticketsPorFecha)]]);
}

it('builds the pending lists in the same process and reports their tickets', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $otraDiaria = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    cargaConfirmadaSinCola($sorteo, ['2026-12-21' => ['000000000000000003', '000000000000000001'], '2026-12-22' => ['000000000000000002']]);

    $this->artisan('poceada:preparar-listas', ['sorteo' => $sorteo->id])
        ->expectsOutputToContain('No hay un sorteo en curso')
        ->expectsOutputToContain('Armada ahora')
        ->expectsOutputToContain('Sin armar: se arma cuando no quedan diarias pendientes.')
        ->expectsOutputToContain('Se armaron 2 listas.')
        ->assertExitCode(0);

    expect(ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->orderBy('id')->pluck('carton_number')->all())->toBe(['000000000000000001', '000000000000000003'])
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $otraDiaria->id)->count())->toBe(1)
        ->and($diaria->refresh()->lista_armada_en)->not->toBeNull()
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    Queue::assertNothingPushed();
});

it('builds the final once the dailies are drawn', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21')->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);
    cargaConfirmadaSinCola($sorteo, ['2026-12-21' => ['000000000000000001', '000000000000000002'], '2026-12-20' => ['000000000000000009']]);

    $this->artisan('poceada:preparar-listas', ['sorteo' => $sorteo->id, '--instancia' => $final->id])
        ->expectsOutputToContain('Se armó 1 lista.')
        ->assertExitCode(0);

    expect(ParticipanteSorteo::where('instancia_sorteo_id', $final->id)->count())->toBe(2)
        ->and($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-21']);
});

it('refuses while a draw is in progress', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    cargaConfirmadaSinCola($sorteo, ['2026-12-21' => ['000000000000000001']]);
    Cache::add("sorteo:turno:{$sorteo->id}", 'x', 10);

    $this->artisan('poceada:preparar-listas', ['sorteo' => $sorteo->id])
        ->expectsOutputToContain('Hay un sorteo en curso')
        ->assertExitCode(1);

    expect($diaria->refresh()->lista_armada_en)->toBeNull();
});

it('refuses while a file is being processed or waits for confirmation', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']], ImportStatus::PorConfirmar);

    $this->artisan('poceada:preparar-listas', ['sorteo' => $sorteo->id])
        ->expectsOutputToContain('Confírmalo o descártalo')
        ->assertExitCode(1);

    expect($diaria->refresh()->lista_armada_en)->toBeNull();
});

it('explains why an instance with winners is not built again', function () {
    $ganador = ganadorPoceada();

    $this->artisan('poceada:preparar-listas', ['sorteo' => $ganador->instanciaSorteo->sorteo_id, '--instancia' => $ganador->instancia_sorteo_id])
        ->expectsOutputToContain('La instancia ya tiene ganadores')
        ->expectsOutputToContain('No se armó ninguna lista.')
        ->assertExitCode(0);
});

it('rejects a sorteo that is not Poceada or an instance of another sorteo', function () {
    $padron = crearSorteo();
    $sorteo = sorteoPoceada();

    $this->artisan('poceada:preparar-listas', ['sorteo' => $padron->sorteo->id])
        ->expectsOutputToContain('no es de modalidad Estímulo Poceada')
        ->assertExitCode(1);

    $this->artisan('poceada:preparar-listas', ['sorteo' => $sorteo->id, '--instancia' => $padron->instancia->id])
        ->expectsOutputToContain("La instancia {$padron->instancia->id} no es del sorteo")
        ->assertExitCode(1);

    $this->artisan('poceada:preparar-listas', ['sorteo' => 999])
        ->expectsOutputToContain('No existe el sorteo 999.')
        ->assertExitCode(1);
});
