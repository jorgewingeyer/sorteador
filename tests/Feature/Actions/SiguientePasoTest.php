<?php

use App\Actions\Instancia\SiguientePaso;
use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Sorteo\ResumenSorteo;
use App\Actions\Sorteo\VerificarSorteoPosible;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\PasoInstancia;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;

function paso(object $caso): PasoInstancia
{
    $sorteo = $caso->sorteo->fresh();

    return SiguientePaso::execute($caso->instancia->fresh(), $sorteo, $sorteo->ultimoImport);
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
