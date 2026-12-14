<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\ExecuteSorteoAction;
use App\Contracts\RandomizerContract;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\PremioInstancia;
use App\Models\SorteoAudit;
use App\Services\Randomizer\CryptographicRandomizer;
use Illuminate\Support\Facades\Queue;

/**
 * Generador espía: anota el rango de cada pedido y devuelve siempre el máximo. Con él, una prueba que pasa
 * de casualidad con el primer cartón de la lista falla: el ganador tiene que ser el último.
 */
class GeneradorEspia implements RandomizerContract
{
    /** @var list<array{0: int, 1: int}> */
    public array $pedidos = [];

    public function randomInt(int $min, int $max): int
    {
        $this->pedidos[] = [$min, $max];

        return $max;
    }
}

function espiarGenerador(): GeneradorEspia
{
    $espia = new GeneradorEspia;
    app()->instance(RandomizerContract::class, $espia);

    return $espia;
}

/**
 * Sortea con el espía y comprueba, contra la lista tal como estaba al sortear (por id, sin los cartones
 * que el sorteo descarta antes de elegir), que el generador se usó una sola vez, con el rango de toda la
 * lista, y que el ganador y la auditoría corresponden al índice devuelto.
 *
 * @param  array<int, string>  $descartados  Cartones que el sorteo saca de la lista antes de elegir
 * @return string Cartón ganador
 */
function sortearConEspia(GeneradorEspia $espia, InstanciaSorteo $instancia, array $descartados = []): string
{
    $lista = ParticipanteSorteo::where('instancia_sorteo_id', $instancia->id)
        ->orderBy('id')
        ->pluck('carton_number')
        ->reject(fn (string $carton): bool => in_array($carton, $descartados, true))
        ->values()
        ->all();
    $pedidosAntes = count($espia->pedidos);

    $resultado = sortear($instancia);

    $auditoria = SorteoAudit::where('instancia_sorteo_id', $instancia->id)->latest('id')->firstOrFail();
    $ultimo = count($lista) - 1;

    expect(array_slice($espia->pedidos, $pedidosAntes))->toBe([[0, $ultimo]])
        ->and($auditoria->participants_pool_size)->toBe(count($lista))
        ->and($auditoria->snapshot_data['random_index_selected'])->toBe($ultimo)
        ->and($auditoria->snapshot_data['pool_sha256'])->toBe(hash('sha256', implode("\n", $lista)."\n"))
        ->and($resultado['carton_number'])->toBe($lista[$ultimo])
        ->and($auditoria->winning_carton_number)->toBe($lista[$ultimo]);

    return $resultado['carton_number'];
}

it('draws with the cryptographic generator', function () {
    $accion = app(ExecuteSorteoAction::class);
    $generador = (new ReflectionProperty(ExecuteSorteoAction::class, 'randomizer'))->getValue($accion);

    expect(app(RandomizerContract::class))->toBeInstanceOf(CryptographicRandomizer::class)
        ->and($generador)->toBeInstanceOf(CryptographicRandomizer::class);
});

it('gets every value of the range from the cryptographic generator, and only those', function () {
    $generador = new CryptographicRandomizer;
    $vistos = [];

    for ($i = 0; $i < 2000; $i++) {
        $valor = $generador->randomInt(0, 4);
        $vistos[$valor] = ($vistos[$valor] ?? 0) + 1;
    }

    ksort($vistos);

    expect(array_keys($vistos))->toBe([0, 1, 2, 3, 4])
        ->and(min($vistos))->toBeGreaterThan(300)
        ->and($generador->randomInt(7, 7))->toBe(7)
        ->and(fn () => $generador->randomInt(1, 0))->toThrow(ValueError::class);
});

it('uses the index of the generator as the position in the list ordered by id, in a padron', function () {
    $caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002', '1003', '1004', '1005']);
    $segunda = InstanciaSorteo::create([
        'sorteo_id' => $caso->sorteo->id,
        'nombre' => 'Instancia 2',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    PremioInstancia::create(['instancia_sorteo_id' => $segunda->id, 'premio_id' => $caso->premios[0]->premio_id, 'posicion' => 1, 'cantidad' => 1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    CleanParticipantesAction::execute($segunda->id);
    $espia = espiarGenerador();

    $primero = sortearConEspia($espia, $caso->instancia);
    $segundo = sortearConEspia($espia, $caso->instancia);

    expect(ParticipanteSorteo::where('instancia_sorteo_id', $segunda->id)->pluck('carton_number'))->toContain($primero, $segundo);

    $tercero = sortearConEspia($espia, $segunda, descartados: [$primero, $segundo]);

    expect($espia->pedidos)->toHaveCount(3)
        ->and(array_unique([$primero, $segundo, $tercero]))->toHaveCount(3)
        ->and(SorteoAudit::where('instancia_sorteo_id', $segunda->id)->sole()->participants_pool_size)->toBe(3)
        ->and(Ganador::where('instancia_sorteo_id', $segunda->id)->sole()->carton_number)->toBe($tercero);
});

it('uses the index of the generator as the position in the list ordered by id, in a Poceada daily and final', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, [
        '2026-12-21' => ['000000000000000040', '000000000000000010', '000000000000000030', '000000000000000020'],
        '2026-12-22' => ['000000000000000005', '000000000000000050'],
    ]);
    $diaria = diariaPoceada($sorteo, '2026-12-21', [1, 1]);
    $otraDiaria = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo, [1, 1]);
    ArmarListaPoceada::execute($diaria->id);
    ArmarListaPoceada::execute($otraDiaria->id);
    $espia = espiarGenerador();

    $ganadoresDiaria = [sortearConEspia($espia, $diaria), sortearConEspia($espia, $diaria)];
    sortearConEspia($espia, $otraDiaria);
    ArmarListaPoceada::execute($final->id);

    $ganadoresFinal = [sortearConEspia($espia, $final), sortearConEspia($espia, $final)];

    expect($ganadoresDiaria)->toBe(['000000000000000040', '000000000000000030'])
        ->and($ganadoresFinal)->toBe(['000000000000000050', '000000000000000040'])
        ->and($espia->pedidos)->toBe([[0, 3], [0, 2], [0, 1], [0, 5], [0, 4]])
        ->and($final->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('does not always draw the same position with the real generator', function () {
    $indices = [];

    for ($i = 0; $i < 40; $i++) {
        $caso = crearSorteo(cartones: ['1001', '1002', '1003', '1004']);
        CleanParticipantesAction::execute($caso->instancia->id);
        sortear($caso->instancia);
        $indices[] = SorteoAudit::where('instancia_sorteo_id', $caso->instancia->id)->sole()->snapshot_data['random_index_selected'];
    }

    expect(min($indices))->toBeGreaterThanOrEqual(0)
        ->and(max($indices))->toBeLessThanOrEqual(3)
        ->and(array_unique($indices))->not->toHaveCount(1);
});
