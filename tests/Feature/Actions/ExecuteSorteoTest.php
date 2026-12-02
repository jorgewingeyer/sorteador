<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\ParticipanteSorteo;
use App\Models\SorteoAudit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

it('reads the state, the pool and the prizes inside the transaction, locking the instance first', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);

    $nivelInicial = DB::transactionLevel();
    $lecturas = [];
    DB::listen(function (QueryExecuted $query) use (&$lecturas): void {
        $lecturas[] = ['sql' => $query->sql, 'nivel' => DB::transactionLevel()];
    });

    sortear($caso->instancia);

    expect($lecturas[0]['sql'])->toContain('from "instancias_sorteo"')
        ->and(collect($lecturas)->pluck('nivel')->min())->toBeGreaterThan($nivelInicial);

    if (DB::getDriverName() === 'pgsql') {
        expect($lecturas[0]['sql'])->toContain('for update');
    }
});

it('registers only the holders of the current padron as winners', function () {
    $caso = crearSorteo(cartones: ['1001']);
    $vigente = crearImport($caso->sorteo, ['1001'], 'nuevo');
    CleanParticipantesAction::execute($caso->instancia->id);

    sortear($caso->instancia);

    expect(Ganador::sole()->inscripto->dni)->toBe('nuevo-1001')
        ->and(Ganador::sole()->inscripto->import_log_id)->toBe($vigente->id);
});

it('refuses to draw from a pool built with a previous padron', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    crearImport($caso->sorteo, ['9999'], 'nuevo');

    expect(fn () => sortear($caso->instancia))->toThrow(Exception::class, 'padrón anterior');
    expect(Ganador::count())->toBe(0);

    CleanParticipantesAction::execute($caso->instancia->id);

    expect(sortear($caso->instancia)['carton_number'])->toBe('9999');
});

it('counts a shared carton as a single prize', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002']);
    Inscripto::create([
        'sorteo_id' => $caso->sorteo->id,
        'import_log_id' => $caso->import->id,
        'dni' => 'otro-titular',
        'full_name' => 'Otro titular',
        'carton_number' => '1001',
    ]);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(0);

    expect(sortear($caso->instancia)['carton_number'])->toBe('1001')
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente);

    expect(sortear($caso->instancia)['carton_number'])->toBe('1002')
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(Ganador::count())->toBe(3);
});

it('refuses to draw when the sorteo is not active', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    $caso->sorteo->update(['is_active' => false]);

    expect(fn () => sortear($caso->instancia))->toThrow(Exception::class, 'no está activo');
    expect(Ganador::count())->toBe(0);
});

it('refuses to draw before the scheduled day', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    $caso->instancia->update(['fecha_ejecucion' => now()->addDay()->startOfDay()]);

    expect(fn () => sortear($caso->instancia))->toThrow(Exception::class, 'programada');
    expect(Ganador::count())->toBe(0);
});

it('allows drawing at any time of the scheduled day', function () {
    $this->travelTo(now()->setTime(9, 0));
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    $caso->instancia->update(['fecha_ejecucion' => now()->setTime(21, 0)]);

    sortear($caso->instancia);

    expect(Ganador::count())->toBe(1);
});

it('leaves evidence of the exact list and padron used in the audit', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    fijarIndiceSorteado(0);

    $primero = sortear($caso->instancia)['carton_number'];
    sortear($caso->instancia);

    [$auditoria1, $auditoria2] = SorteoAudit::orderBy('id')->get()->pluck('snapshot_data')->all();

    expect($primero)->toBe('1001')
        ->and($auditoria1['import_log_id'])->toBe($caso->import->id)
        ->and($auditoria1['pool_sha256'])->toBe(hash('sha256', "1001\n1002\n"))
        ->and($auditoria2['pool_sha256'])->toBe(hash('sha256', "1002\n"));
});

it('does not rebuild the pool of a finished instance', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $restantes = ParticipanteSorteo::count();

    expect(fn () => CleanParticipantesAction::execute($caso->instancia->id))->toThrow(Exception::class, 'finaliz');
    expect(ParticipanteSorteo::count())->toBe($restantes);
});
