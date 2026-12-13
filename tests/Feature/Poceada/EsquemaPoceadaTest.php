<?php

use App\Enums\ImportStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\TicketPoceada;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * @return array<string, mixed>
 */
function datosGanadorPoceada(): array
{
    $sorteo = sorteoPoceada();
    $instancia = diariaPoceada($sorteo, '2026-12-21');

    return [
        'sorteo' => $sorteo,
        'instancia_sorteo_id' => $instancia->id,
        'carton_number' => '000000000000000001',
        'premio_instancia_id' => $instancia->premiosInstancia()->first()->id,
        'winning_position' => 1,
    ];
}

it('stores a winner with a ticket and no person', function () {
    $datos = datosGanadorPoceada();
    $carga = cargaPoceada($datos['sorteo'], ['2026-12-21' => ['000000000000000001']]);
    $ticket = $carga->tickets()->first();
    unset($datos['sorteo']);

    $ganador = Ganador::create($datos + ['inscripto_id' => null, 'ticket_poceada_id' => $ticket->id]);

    expect($ganador->fresh()->ticketPoceada->id_ticket)->toBe('000000000000000001')
        ->and($ganador->inscripto)->toBeNull()
        ->and($carga->status)->toBe(ImportStatus::Completada);
});

it('rejects the same ticket twice in a sorteo', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    $repetido = $carga->tickets()->first()->replicate()->toArray();

    expect(fn () => TicketPoceada::create($repetido))->toThrow(QueryException::class);
});

it('formats the point of sale', fn () => expect((new TicketPoceada(['zona' => 1, 'agencia' => 2, 'subagencia' => 4]))->puntoDeVenta())->toBe('Zona 1 · Agencia 002 · Subagencia 04'));

it('links tickets to their load and sorteo', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001', '000000000000000002'], '2026-12-22' => ['000000000000000003']]);

    expect($carga->tickets)->toHaveCount(3)
        ->and($sorteo->tickets)->toHaveCount(3)
        ->and($carga->tickets->first()->fecha_venta->toDateString())->toBe('2026-12-21')
        ->and($carga->tickets->first()->importe_centavos)->toBe(150000);
});

it('casts the summary and review dates of a load', function () {
    $carga = cargaPoceada(sorteoPoceada(), []);
    $carga->update(['resumen' => ['dias' => 2], 'confirmada_en' => now(), 'status' => ImportStatus::PorConfirmar]);

    expect($carga->fresh()->resumen)->toBe(['dias' => 2])
        ->and($carga->fresh()->confirmada_en)->not->toBeNull()
        ->and($carga->fresh()->status)->toBe(ImportStatus::PorConfirmar)
        ->and(ImportStatus::Descartada->value)->toBe('descartada');
});

it('requires exactly one holder on PostgreSQL', function () {
    $datos = datosGanadorPoceada();
    $sorteo = $datos['sorteo'];
    unset($datos['sorteo']);
    $ticket = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']])->tickets()->first();
    $import = crearImport($sorteo, ['1001']);
    $inscripto = Inscripto::where('import_log_id', $import->id)->first();

    $crear = fn (?int $inscriptoId, ?int $ticketId) => fn () => DB::transaction(
        fn () => Ganador::create($datos + ['inscripto_id' => $inscriptoId, 'ticket_poceada_id' => $ticketId])
    );

    expect($crear(null, null))->toThrow(QueryException::class)
        ->and($crear($inscripto->id, $ticket->id))->toThrow(QueryException::class)
        ->and($crear($inscripto->id, null)())->toBeInstanceOf(Ganador::class);

    $cascada = DB::selectOne("select rc.delete_rule from information_schema.referential_constraints rc join information_schema.key_column_usage kcu on kcu.constraint_name = rc.constraint_name where kcu.table_name = 'ganadores' and kcu.column_name = 'inscripto_id'");
    expect($cascada->delete_rule)->toBe('CASCADE');
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK solo en PostgreSQL');
