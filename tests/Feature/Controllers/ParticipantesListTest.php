<?php

use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('searches by name without distinguishing case', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);
    Inscripto::where('carton_number', '1001')->update(['full_name' => 'Juana Pérez']);

    $this->getJson(route('participantes.list', ['sorteo_id' => $caso->sorteo->id, 'q' => 'JUANA']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.carton_number', '1001');
});

it('does not repeat or skip rows between pages when the sort column has ties', function (string $direction) {
    $cartones = array_map('strval', range(1, 30));
    $caso = crearSorteo(cartones: $cartones);
    Inscripto::query()->update(['created_at' => now(), 'full_name' => 'Igual']);

    $vistos = collect([1, 2, 3])->flatMap(fn (int $page) => $this->getJson(route('participantes.list', [
        'sorteo_id' => $caso->sorteo->id, 'per_page' => 10, 'page' => $page, 'sort' => 'full_name', 'direction' => $direction,
    ]))->json('data.*.id'));

    $ids = Inscripto::orderBy('id', $direction)->pluck('id')->all();
    expect($vistos->all())->toBe($ids);
})->with(['asc', 'desc']);

it('limits the page size', function (int $pedido, int $esperado) {
    $caso = crearSorteo();

    $this->getJson(route('participantes.list', ['sorteo_id' => $caso->sorteo->id, 'per_page' => $pedido]))
        ->assertOk()
        ->assertJsonPath('meta.per_page', $esperado);

    $this->getJson(route('sorteo.list', ['per_page' => $pedido]))
        ->assertOk()
        ->assertJsonPath('meta.per_page', $esperado);
})->with([
    'enorme' => [1000000, 100],
    'negativo' => [-5, 1],
    'normal' => [20, 20],
]);

it('counts only the current padron in the stats', function () {
    $caso = crearSorteo(cartones: ['1001', '1002', '1003']);
    $vigente = crearImport($caso->sorteo, ['5001'], 'nuevo');
    Inscripto::create(['sorteo_id' => $caso->sorteo->id, 'import_log_id' => $vigente->id, 'dni' => 'otro', 'full_name' => 'Otro', 'carton_number' => '5001']);

    $this->getJson(route('participantes.stats', ['sorteo_id' => $caso->sorteo->id]))
        ->assertOk()
        ->assertJson(['total_registros' => 2, 'total_cartones_unicos' => 1, 'duplicados' => 1]);
});

it('uses the active sorteo in the stats when none is given', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);

    $this->getJson(route('participantes.stats'))
        ->assertOk()
        ->assertJson(['sorteo_id' => $caso->sorteo->id, 'total_registros' => 2]);
});

it('returns a preview of the import errors with the total count', function () {
    $caso = crearSorteo();
    ImportLog::query()->update(['error_log' => null]);
    $caso->import->update(['error_log' => array_map(
        fn (int $linea) => ['type' => $linea <= 130 ? 'duplicate' : 'validation', 'line' => $linea, 'error' => 'x'],
        range(1, 150),
    )]);

    $this->getJson(route('participantes.logs', ['sorteo_id' => $caso->sorteo->id]))
        ->assertOk()
        ->assertJsonCount(100, 'data.0.error_log')
        ->assertJsonPath('data.0.error_count', 150)
        ->assertJsonPath('data.0.duplicate_count', 130)
        ->assertJsonMissingPath('data.0.processed_chunks');
});

it('tells the existing rows apart from the discarded ones in the import log', function () {
    $caso = crearSorteo();
    $caso->import->update([
        'total_rows' => 10,
        'imported_rows' => 4,
        'skipped_rows' => 6,
        'error_log' => [
            ['type' => 'duplicate', 'line' => 3, 'error' => 'x'],
            ['type' => 'validation', 'line' => 5, 'error' => 'x'],
            ['type' => 'exception', 'line' => 0, 'error' => 'falla general, no es una fila'],
        ],
    ]);

    $this->getJson(route('participantes.logs', ['sorteo_id' => $caso->sorteo->id]))
        ->assertJsonPath('data.0.existing_rows', 4);
});
