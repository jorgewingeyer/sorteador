<?php

use App\Enums\ModalidadSorteo;
use App\Models\Sorteo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;

/*
 * Las pruebas revierten migraciones: arman el esquema ellas mismas, sin RefreshDatabase (ver tests/Pest.php).
 */

const MENSAJE_DE_REVERSION = 'Hay datos de Estímulo Poceada: restaurar desde el respaldo en lugar de revertir.';

/**
 * Las migraciones de Poceada, en el orden en que se revierten.
 */
const MIGRACIONES_DE_POCEADA = [
    '2026_12_12_100200_add_poceada_columns_to_import_logs_and_ganadores',
    '2026_12_12_100100_create_tickets_poceada_table',
    '2026_12_12_100000_add_modalidad_to_sorteos_and_instancias',
];

function migracionDePoceada(string $nombre): Migration
{
    return require database_path("migrations/{$nombre}.php");
}

dataset('migraciones de Poceada', MIGRACIONES_DE_POCEADA);

beforeEach(function () {
    $this->artisan('migrate:fresh')->assertSuccessful();
});

afterAll(function () {
    RefreshDatabaseState::$migrated = false;
});

it('refuses to roll back while there is a Poceada sorteo', function (string $migracion) {
    sorteoPoceada();

    expect(fn () => migracionDePoceada($migracion)->down())->toThrow(RuntimeException::class, MENSAJE_DE_REVERSION)
        ->and(Schema::hasColumn('sorteos', 'modalidad'))->toBeTrue()
        ->and(Schema::hasTable('tickets_poceada'))->toBeTrue()
        ->and(Schema::hasColumn('ganadores', 'ticket_poceada_id'))->toBeTrue();
})->with('migraciones de Poceada');

it('refuses to roll back while there are tickets, even without a Poceada sorteo', function (string $migracion) {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    Sorteo::query()->whereKey($sorteo->id)->update(['modalidad' => ModalidadSorteo::Padron]);

    expect(fn () => migracionDePoceada($migracion)->down())->toThrow(RuntimeException::class, MENSAJE_DE_REVERSION);
})->with('migraciones de Poceada');

it('refuses to roll back while a winner has a ticket', function () {
    $ganador = ganadorPoceada();
    Sorteo::query()->whereKey($ganador->instanciaSorteo->sorteo_id)->update(['modalidad' => ModalidadSorteo::Padron]);

    expect(fn () => migracionDePoceada(MIGRACIONES_DE_POCEADA[0])->down())->toThrow(RuntimeException::class, MENSAJE_DE_REVERSION);
});

it('rolls back without Poceada data, also when the earlier rollbacks already removed tables and columns', function () {
    crearSorteo();

    foreach (MIGRACIONES_DE_POCEADA as $migracion) {
        migracionDePoceada($migracion)->down();
    }

    expect(Schema::hasColumn('sorteos', 'modalidad'))->toBeFalse()
        ->and(Schema::hasTable('tickets_poceada'))->toBeFalse()
        ->and(Schema::hasColumn('ganadores', 'ticket_poceada_id'))->toBeFalse();

    foreach (array_reverse(MIGRACIONES_DE_POCEADA) as $migracion) {
        migracionDePoceada($migracion)->up();
    }

    expect(Schema::hasColumn('sorteos', 'modalidad'))->toBeTrue()
        ->and(Schema::hasTable('tickets_poceada'))->toBeTrue()
        ->and(Schema::hasColumn('ganadores', 'ticket_poceada_id'))->toBeTrue();
});
