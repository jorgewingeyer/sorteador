<?php

use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use Illuminate\Support\Facades\DB;

it('builds and draws a final of 1.2 million tickets in time', function () {
    $sorteo = sorteoPoceada();
    $carga = ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'volumen.txt',
        'total_rows' => 1_200_000,
        'imported_rows' => 1_200_000,
        'status' => ImportStatus::Completada,
    ]);

    DB::statement("
        INSERT INTO tickets_poceada (
            sorteo_id, import_log_id, id_ticket, fecha_venta, vendido_en, zona, agencia, subagencia,
            terminal, nro_sorteo, id_transaccion, importe_centavos, cantidad_apuestas, estado, linea, created_at
        )
        SELECT
            ?, ?, lpad(g::text, 18, '0'),
            DATE '2026-12-21' + (g * 5 / 1200001),
            (DATE '2026-12-21' + (g * 5 / 1200001))::timestamp + TIME '10:00:00',
            1, 2, 4, '000000000001', 2393, lpad(g::text, 10, '0'), 150000, 1, NULL, g, now()
        FROM generate_series(1, 1200000) AS g
    ", [$sorteo->id, $carga->id]);

    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25'] as $fecha) {
        diariaPoceada($sorteo, $fecha);
    }
    InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $final = finalPoceada($sorteo);

    $inicio = hrtime(true);
    $tickets = ArmarListaPoceada::execute($final->id);
    $armado = (hrtime(true) - $inicio) / 1e9;

    $inicio = hrtime(true);
    $resultado = sortear($final);
    $sorteoSegundos = (hrtime(true) - $inicio) / 1e9;

    fwrite(STDERR, sprintf("armado %.2f s, sorteo %.2f s\n", $armado, $sorteoSegundos));

    expect($tickets)->toBe(1_200_000)
        ->and($resultado)->not->toBeEmpty()
        ->and($armado)->toBeLessThan(60.0)
        ->and($sorteoSegundos)->toBeLessThan(5.0);
})->skip(fn () => DB::connection()->getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('volumen');
