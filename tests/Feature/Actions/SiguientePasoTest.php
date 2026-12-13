<?php

use App\Actions\Instancia\SiguientePaso;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\DetalleSorteo;
use App\Actions\Sorteo\ResumenSorteo;
use App\Actions\Sorteo\VerificarSorteoPosible;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\PasoInstancia;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;

function paso(object $caso): PasoInstancia
{
    $sorteo = $caso->sorteo->fresh();

    return SiguientePaso::execute($caso->instancia->fresh(), $sorteo, $sorteo->ultimoImport);
}

/**
 * Sorteo Poceada activo con una carga confirmada y una diaria del 21/12 lista para sortear.
 *
 * @return object{sorteo: Sorteo, diaria: InstanciaSorteo}
 */
function casoPoceada(): object
{
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001', '000000000000000002']]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);

    return (object) ['sorteo' => $sorteo, 'diaria' => $diaria];
}

function pasoPoceada(InstanciaSorteo $instancia): PasoInstancia
{
    $sorteo = Sorteo::findOrFail($instancia->sorteo_id);

    return SiguientePaso::execute($instancia->fresh(), $sorteo, $sorteo->ultimoImport);
}

beforeEach(function () {
    $this->caso = crearSorteo(cantidades: [2]);
    CleanParticipantesAction::execute($this->caso->instancia->id);
});

it('says the instance is ready exactly when it can be drawn', function () {
    expect(paso($this->caso))->toBe(PasoInstancia::Lista);

    VerificarSorteoPosible::execute($this->caso->instancia->fresh());
});

it('says what is missing, and the instance cannot be drawn', function (Closure $cambio, PasoInstancia $esperado) {
    $cambio($this->caso);

    expect(paso($this->caso))->toBe($esperado)
        ->and(fn () => VerificarSorteoPosible::execute($this->caso->instancia->fresh()))->toThrow(Exception::class);
})->with([
    'finalizada' => [fn (object $c) => $c->instancia->update(['estado' => InstanciaStatus::Finalizada]), PasoInstancia::Finalizada],
    'padrón en proceso' => [fn (object $c) => ImportLog::create(['sorteo_id' => $c->sorteo->id, 'file_name' => 'x', 'total_rows' => 1, 'status' => ImportStatus::Procesando]), PasoInstancia::PadronProcesando],
    'padrón incompleto' => [fn (object $c) => ImportLog::create(['sorteo_id' => $c->sorteo->id, 'file_name' => 'x', 'total_rows' => 1, 'status' => ImportStatus::Fallida]), PasoInstancia::PadronIncompleto],
    'sin premios' => [fn (object $c) => PremioInstancia::query()->delete(), PasoInstancia::SinPremios],
    'lista vacía' => [fn (object $c) => $c->instancia->participantesSorteo()->delete(), PasoInstancia::SinLista],
    'lista de un padrón anterior' => [fn (object $c) => crearImport($c->sorteo, ['9999'], 'nuevo'), PasoInstancia::ListaVieja],
    'sorteo inactivo' => [fn (object $c) => $c->sorteo->update(['is_active' => false]), PasoInstancia::SorteoInactivo],
    'programada' => [fn (object $c) => $c->instancia->update(['fecha_ejecucion' => now()->addDays(2)]), PasoInstancia::Programada],
]);

it('asks for the padron first', function () {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    $instancia = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'I', 'fecha_ejecucion' => now(), 'estado' => InstanciaStatus::Pendiente]);

    expect(SiguientePaso::execute($instancia, $sorteo, null))->toBe(PasoInstancia::SinPadron);
});

it('uses the latest import of the sorteo', function () {
    $nuevo = crearImport($this->caso->sorteo, ['9999'], 'nuevo');

    expect($this->caso->sorteo->fresh()->ultimoImport->id)->toBe($nuevo->id);
});

it('summarizes the most urgent step of the pending instances', function () {
    $sorteo = $this->caso->sorteo;
    $sinPremios = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'Dos', 'fecha_ejecucion' => now()->addDay()->setTime(21, 0), 'estado' => InstanciaStatus::Pendiente]);
    CleanParticipantesAction::execute($sinPremios->id);

    expect(ResumenSorteo::execute($sorteo->fresh()))->toMatchArray([
        'paso' => PasoInstancia::SinPremios,
        'cantidad' => 1,
        'proxima' => $this->caso->instancia->fecha_ejecucion->format('Y-m-d\TH:i'),
        'ganadores' => 0,
    ]);
});

it('summarizes a finished sorteo and one without instances', function () {
    sortear($this->caso->instancia);
    sortear($this->caso->instancia);

    expect(ResumenSorteo::execute($this->caso->sorteo->fresh()))->toBe([
        'paso' => PasoInstancia::Finalizada, 'cantidad' => 1, 'proxima' => null, 'ganadores' => 2,
    ]);

    $vacio = Sorteo::create(['nombre' => 'Vacío', 'instancias_por_sorteo' => 1]);

    expect(ResumenSorteo::execute($vacio))->toBe(['paso' => null, 'cantidad' => 0, 'proxima' => null, 'ganadores' => 0]);
});

it('prefers what can be drawn today over what is scheduled for later', function () {
    $sorteo = $this->caso->sorteo;
    $futura = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'Dos', 'fecha_ejecucion' => now()->addDays(3), 'estado' => InstanciaStatus::Pendiente]);
    CleanParticipantesAction::execute($futura->id);
    PremioInstancia::create(['instancia_sorteo_id' => $futura->id, 'premio_id' => $this->caso->premios[0]->premio_id, 'posicion' => 1, 'cantidad' => 1]);

    expect(ResumenSorteo::execute($sorteo->fresh())['paso'])->toBe(PasoInstancia::Lista);
});

it('reports the next step of Poceada instances', function (Closure $cambio, PasoInstancia $esperado) {
    $caso = casoPoceada();

    expect(pasoPoceada($cambio($caso)))->toBe($esperado);
})->with([
    'finalizada, aunque haya un archivo por confirmar' => [function (object $c): InstanciaSorteo {
        cargaPoceada($c->sorteo, ['2026-12-22' => ['000000000000000003']], ImportStatus::PorConfirmar);
        $c->diaria->update(['estado' => InstanciaStatus::Finalizada]);

        return $c->diaria;
    }, PasoInstancia::Finalizada],
    'archivo en proceso, aunque falten premios' => [function (object $c): InstanciaSorteo {
        cargaPoceada($c->sorteo, ['2026-12-22' => ['000000000000000003']], ImportStatus::Procesando);
        PremioInstancia::query()->delete();

        return $c->diaria;
    }, PasoInstancia::PadronProcesando],
    'archivo por confirmar, aunque falten premios' => [function (object $c): InstanciaSorteo {
        cargaPoceada($c->sorteo, ['2026-12-22' => ['000000000000000003']], ImportStatus::PorConfirmar);
        PremioInstancia::query()->delete();

        return $c->diaria;
    }, PasoInstancia::ArchivoPorConfirmar],
    'sin premios, aunque falte la lista' => [function (object $c): InstanciaSorteo {
        PremioInstancia::query()->delete();
        $c->diaria->update(['lista_armada_en' => null]);

        return $c->diaria;
    }, PasoInstancia::SinPremios],
    'final con diarias pendientes y sin lista' => [fn (object $c): InstanciaSorteo => finalPoceada($c->sorteo), PasoInstancia::DiariasPendientes],
    'sin lista, aunque el sorteo esté inactivo' => [function (object $c): InstanciaSorteo {
        $c->diaria->update(['lista_armada_en' => null]);
        $c->diaria->participantesSorteo()->delete();
        $c->sorteo->update(['is_active' => false]);

        return $c->diaria;
    }, PasoInstancia::SinLista],
    'lista armada sin tickets, aunque el sorteo esté inactivo' => [function (object $c): InstanciaSorteo {
        $sinTickets = diariaPoceada($c->sorteo, '2026-12-23');
        ArmarListaPoceada::execute($sinTickets->id);
        $c->sorteo->update(['is_active' => false]);

        return $sinTickets;
    }, PasoInstancia::SinTickets],
    'sorteo inactivo, aunque esté programada' => [function (object $c): InstanciaSorteo {
        $c->sorteo->update(['is_active' => false]);
        $c->diaria->update(['fecha_ejecucion' => now()->addDays(2)]);

        return $c->diaria;
    }, PasoInstancia::SorteoInactivo],
    'programada' => [function (object $c): InstanciaSorteo {
        $c->diaria->update(['fecha_ejecucion' => now()->addDays(2)]);

        return $c->diaria;
    }, PasoInstancia::Programada],
    'lista' => [fn (object $c): InstanciaSorteo => $c->diaria, PasoInstancia::Lista],
    'lista, aunque un archivo posterior haya fallado' => [function (object $c): InstanciaSorteo {
        cargaPoceada($c->sorteo, ['2026-12-22' => ['000000000000000003']], ImportStatus::Fallida);

        return $c->diaria;
    }, PasoInstancia::Lista],
    'final lista, con las diarias terminadas' => [function (object $c): InstanciaSorteo {
        $c->diaria->update(['estado' => InstanciaStatus::Finalizada]);
        $final = finalPoceada($c->sorteo);
        ArmarListaPoceada::execute($final->id);

        return $final;
    }, PasoInstancia::Lista],
]);

it('reports the steps of every Poceada instance without one query per instance', function () {
    $consultasDelDetalle = function (int $diarias): int {
        $sorteo = Sorteo::create(['nombre' => "Poceada {$diarias}", 'instancias_por_sorteo' => 1, 'is_active' => true, 'modalidad' => ModalidadSorteo::Poceada]);
        cargaPoceada($sorteo, ['2026-12-01' => ['000000000000000001']]);
        finalPoceada($sorteo);

        foreach (range(1, $diarias) as $dia) {
            ArmarListaPoceada::execute(diariaPoceada($sorteo, sprintf('2026-12-%02d', $dia))->id);
        }

        $sorteo = $sorteo->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $pasos = array_column(DetalleSorteo::execute($sorteo)['instancias'], 'paso');
        DB::disableQueryLog();

        expect($pasos)->toContain(PasoInstancia::Lista->value, PasoInstancia::DiariasPendientes->value);

        return count(DB::getQueryLog());
    };

    expect($consultasDelDetalle(6))->toBe($consultasDelDetalle(1));
});

it('summarizes a Poceada sorteo by its dailies while the final waits for them', function () {
    $caso = casoPoceada();
    finalPoceada($caso->sorteo);
    $sorteo = Sorteo::with(['ultimoImport', 'instancias'])->findOrFail($caso->sorteo->id);

    expect(ResumenSorteo::execute($sorteo))->toMatchArray(['paso' => PasoInstancia::Lista, 'cantidad' => 1]);
});
