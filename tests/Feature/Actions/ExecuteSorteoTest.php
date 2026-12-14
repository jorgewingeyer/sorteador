<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Sorteo\VerificarSorteoPosible;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\PremioInstancia;
use App\Models\SorteoAudit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Lista de la instancia en el orden en que se sortea (por id). Las pruebas calculan desde acá el cartón y el
 * hash esperados: no dependen del orden en que el armado inserta los cartones.
 *
 * @return array<int, string>
 */
function listaEnOrdenDeSorteo(InstanciaSorteo $instancia): array
{
    return ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
}

/**
 * SHA-256 de una lista como lo registra la auditoría: un cartón por línea, cada uno terminado en "\n".
 *
 * @param  array<int, string>  $cartones
 */
function hashDeLista(array $cartones): string
{
    return hash('sha256', implode('', array_map(fn (string $carton): string => $carton."\n", $cartones)));
}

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
    [$primero, $segundo] = listaEnOrdenDeSorteo($caso->instancia);

    expect(sortear($caso->instancia)['carton_number'])->toBe($primero)
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(Ganador::where('carton_number', $primero)->count())->toBe($primero === '1001' ? 2 : 1);

    expect(sortear($caso->instancia)['carton_number'])->toBe($segundo)
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(Ganador::count())->toBe(3)
        ->and(Ganador::where('carton_number', '1001')->count())->toBe(2);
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
    $lista = listaEnOrdenDeSorteo($caso->instancia);

    $primero = sortear($caso->instancia)['carton_number'];
    sortear($caso->instancia);

    [$auditoria1, $auditoria2] = SorteoAudit::orderBy('id')->get()->pluck('snapshot_data')->all();

    expect($lista)->toEqualCanonicalizing(['1001', '1002'])
        ->and($primero)->toBe($lista[0])
        ->and($auditoria1['import_log_id'])->toBe($caso->import->id)
        ->and($auditoria1['pool_sha256'])->toBe(hashDeLista($lista))
        ->and($auditoria2['pool_sha256'])->toBe(hashDeLista([$lista[1]]));
});

it('does not rebuild the pool of a finished instance', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $restantes = ParticipanteSorteo::count();

    expect(fn () => CleanParticipantesAction::execute($caso->instancia->id))->toThrow(Exception::class, 'finaliz');
    expect(ParticipanteSorteo::count())->toBe($restantes);
});

/**
 * Suma otra instancia pendiente, con un premio, al sorteo del caso.
 */
function agregarInstancia(object $caso): InstanciaSorteo
{
    $instancia = InstanciaSorteo::create([
        'sorteo_id' => $caso->sorteo->id,
        'nombre' => 'Otra instancia',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    PremioInstancia::create([
        'instancia_sorteo_id' => $instancia->id,
        'premio_id' => $caso->premios[0]->premio_id,
        'posicion' => 1,
        'cantidad' => 1,
    ]);

    return $instancia;
}

it('does not let a carton win in two instances whose lists were prepared beforehand', function () {
    $caso = crearSorteo(cartones: ['1001', '1002', '1003']);
    $segunda = agregarInstancia($caso);
    CleanParticipantesAction::execute($caso->instancia->id);
    CleanParticipantesAction::execute($segunda->id);
    fijarIndiceSorteado(0);
    $primeraLista = listaEnOrdenDeSorteo($caso->instancia);

    $ganadorDeLaPrimera = sortear($caso->instancia)['carton_number'];
    $segundaLista = array_values(array_diff(listaEnOrdenDeSorteo($segunda), [$ganadorDeLaPrimera]));

    expect($ganadorDeLaPrimera)->toBe($primeraLista[0])
        ->and(listaEnOrdenDeSorteo($segunda))->toContain($ganadorDeLaPrimera)
        ->and(sortear($segunda)['carton_number'])->toBe($segundaLista[0])->not->toBe($ganadorDeLaPrimera);

    $auditoria = SorteoAudit::where('instancia_sorteo_id', $segunda->id)->sole();

    expect($auditoria->participants_pool_size)->toBe(2)
        ->and($auditoria->snapshot_data['pool_sha256'])->toBe(hashDeLista($segundaLista));
});

it('excludes the winners of the other instances also when the list is prepared afterwards', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);
    $segunda = agregarInstancia($caso);
    fijarIndiceSorteado(0);

    CleanParticipantesAction::execute($caso->instancia->id);
    $ganadorDeLaPrimera = sortear($caso->instancia)['carton_number'];
    CleanParticipantesAction::execute($segunda->id);
    $otro = $ganadorDeLaPrimera === '1001' ? '1002' : '1001';

    expect(listaEnOrdenDeSorteo($segunda))->toBe([$otro])
        ->and(sortear($segunda)['carton_number'])->toBe($otro);
});

it('does not exclude the winners of other sorteos', function () {
    $otro = crearSorteo(cartones: ['1001']);
    CleanParticipantesAction::execute($otro->instancia->id);
    sortear($otro->instancia);

    $caso = crearSorteo(cartones: ['1001', '1002']);
    CleanParticipantesAction::execute($caso->instancia->id);
    $lista = listaEnOrdenDeSorteo($caso->instancia);
    fijarIndiceSorteado((int) array_search('1001', $lista, true));

    expect($lista)->toEqualCanonicalizing(['1001', '1002'])
        ->and(sortear($caso->instancia)['carton_number'])->toBe('1001');
});

it('refuses to draw when every carton of the list already won', function () {
    $caso = crearSorteo(cartones: ['1001']);
    $segunda = agregarInstancia($caso);
    CleanParticipantesAction::execute($caso->instancia->id);
    CleanParticipantesAction::execute($segunda->id);
    sortear($caso->instancia);

    expect(fn () => sortear($segunda))->toThrow(Exception::class, 'No hay participantes habilitados')
        ->and(fn () => VerificarSorteoPosible::execute($segunda))->toThrow(Exception::class, 'No hay participantes habilitados')
        ->and(Ganador::count())->toBe(1)
        ->and($segunda->refresh()->estado)->toBe(InstanciaStatus::Pendiente);
});

it('locks the sorteo before reading its winners, so two instances cannot draw at once', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);

    $consultas = [];
    DB::listen(function (QueryExecuted $query) use (&$consultas): void {
        $consultas[] = $query->sql;
    });

    sortear($caso->instancia);

    $bloqueo = collect($consultas)->search(fn (string $sql) => str_contains($sql, 'from "sorteos"'));
    $ganadores = collect($consultas)->search(fn (string $sql) => str_contains($sql, 'from "ganadores"'));

    expect($bloqueo)->toBeLessThan($ganadores);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$bloqueo])->toContain('for update');
    }
});
