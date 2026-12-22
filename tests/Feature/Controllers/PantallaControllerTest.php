<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\DisenoPantalla;
use App\Enums\InstanciaStatus;
use App\Models\AjustesPantalla;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Inicia un sorteo desde la administración y devuelve la respuesta.
 *
 * @return array{turno: string, id: string, segundos: int}
 */
function iniciarEnVivo(InstanciaSorteo $instancia): array
{
    return test()->actingAs(User::factory()->create())
        ->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => $instancia->id])
        ->assertOk()
        ->json();
}

function terminarEnVivo(InstanciaSorteo $instancia, string $turno): TestResponse
{
    return test()->postJson(route('api.sorteo.realizar'), ['instancia_sorteo_id' => $instancia->id, 'turno' => $turno]);
}

function pantalla(): TestResponse
{
    return test()->getJson(route('api.pantalla'))->assertOk();
}

beforeEach(function () {
    $this->caso = crearSorteo(cantidades: [2], cartones: ['1001', '1002', '1003']);
    $this->instancia = $this->caso->instancia;
    CleanParticipantesAction::execute($this->instancia->id);
});

it('tells any screen what is being drawn, without login or session', function () {
    pantalla()
        ->assertJson([
            'sorteo' => ['id' => $this->caso->sorteo->id, 'nombre' => 'Sorteo Test', 'modalidad' => 'padron'],
            'instancia' => ['id' => $this->instancia->id, 'nombre' => 'Instancia 1'],
            'en_vivo' => null,
        ])
        ->assertCookieMissing(config('session.cookie'));
});

it('starts the countdown on the screen when the draw starts in the administration', function () {
    $inicio = iniciarEnVivo($this->instancia);
    $this->travel(2)->seconds();

    $enVivo = pantalla()->json('en_vivo');

    expect($enVivo['id'])->toBe($inicio['id'])
        ->and($enVivo['instancia_sorteo_id'])->toBe($this->instancia->id)
        ->and($enVivo['transcurrido_ms'])->toBeGreaterThanOrEqual(2000)->toBeLessThan(3000)
        ->and($enVivo['segundos'])->toBe($inicio['segundos'])
        ->and($enVivo['ganador'])->toBeNull()
        ->and($enVivo['cancelado'])->toBeFalse();
});

it('shows the winner on the screen without personal data', function () {
    fijarIndiceSorteado(0);
    $inicio = iniciarEnVivo($this->instancia);
    terminarEnVivo($this->instancia, $inicio['turno'])->assertOk();

    $respuesta = pantalla();

    expect($respuesta->json('en_vivo.id'))->toBe($inicio['id'])
        ->and(array_keys($respuesta->json('en_vivo.ganador')))->toBe(['carton_number', 'premio', 'posicion_sorteo', 'total_ganadores', 'timestamp', 'modalidad', 'punto_venta', 'localidad'])
        ->and($respuesta->json('en_vivo.ganador.modalidad'))->toBe('padron')
        ->and($respuesta->json('en_vivo.ganador.punto_venta'))->toBeNull()
        ->and($respuesta->json('en_vivo.ganador.localidad'))->toBeNull()
        ->and($respuesta->json('en_vivo.ganador.carton_number'))->toBe('1001');
});

it('never shows the turn, which allows drawing', function () {
    $inicio = iniciarEnVivo($this->instancia);

    expect(pantalla()->getContent())->not->toContain($inicio['turno']);
});

it('cancels the countdown on the screen when the draw is rejected', function () {
    $inicio = iniciarEnVivo($this->instancia);
    $this->caso->sorteo->inscriptos()->delete();

    terminarEnVivo($this->instancia, $inicio['turno'])->assertUnprocessable();

    expect(pantalla()->json('en_vivo.id'))->toBe($inicio['id'])
        ->and(pantalla()->json('en_vivo.cancelado'))->toBeTrue()
        ->and(pantalla()->json('en_vivo.ganador'))->toBeNull();
});

it('shows the last winner even though its instance is finished', function () {
    $this->instancia->premiosInstancia()->update(['cantidad' => 1]);
    $inicio = iniciarEnVivo($this->instancia);
    terminarEnVivo($this->instancia, $inicio['turno'])->assertOk();

    expect($this->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    pantalla()
        ->assertJsonPath('instancia', null)
        ->assertJsonPath('en_vivo.id', $inicio['id'])
        ->assertJsonPath('en_vivo.ganador.premio', 'Premio 1');
});

it('gives each draw its own id so the screen does not repeat one', function () {
    $primero = iniciarEnVivo($this->instancia);
    terminarEnVivo($this->instancia, $primero['turno']);
    $this->travel($primero['segundos'] + 1)->seconds();
    $segundo = iniciarEnVivo($this->instancia);

    expect($segundo['id'])->not->toBe($primero['id'])
        ->and(pantalla()->json('en_vivo.id'))->toBe($segundo['id'])
        ->and(pantalla()->json('en_vivo.ganador'))->toBeNull();
});

it('forgets an old draw', function () {
    $inicio = iniciarEnVivo($this->instancia);
    terminarEnVivo($this->instancia, $inicio['turno']);

    $this->travel(3)->minutes();

    pantalla()->assertJsonPath('en_vivo', null);
});

it('follows the active sorteo and its next pending instance', function () {
    $otro = crearSorteo();
    $this->caso->sorteo->update(['is_active' => false]);

    pantalla()->assertJsonPath('sorteo.id', $otro->sorteo->id)->assertJsonPath('instancia.id', $otro->instancia->id);

    $otro->sorteo->update(['is_active' => false]);

    pantalla()->assertExactJson(['sorteo' => null, 'instancia' => null, 'en_vivo' => null, 'pantalla' => ['diseno' => 'clasico', 'sonido' => true]]);
});

it('blocks the other instances of the same sorteo, because they share the screen', function () {
    $segunda = InstanciaSorteo::create([
        'sorteo_id' => $this->caso->sorteo->id,
        'nombre' => 'Instancia 2',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    PremioInstancia::create([
        'instancia_sorteo_id' => $segunda->id,
        'premio_id' => $this->caso->premios[0]->premio_id,
        'posicion' => 1,
        'cantidad' => 1,
    ]);
    CleanParticipantesAction::execute($segunda->id);
    $inicio = iniciarEnVivo($this->instancia);

    $this->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => $segunda->id])->assertConflict();
    terminarEnVivo($segunda, $inicio['turno'])->assertConflict();
});

it('does not start a countdown that cannot end in a draw', function (Closure $preparar, string $motivo) {
    $preparar($this->caso);

    $this->actingAs(User::factory()->create())
        ->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => $this->instancia->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $mensaje) => str_contains($mensaje, $motivo));

    pantalla()->assertJsonPath('en_vivo', null);
})->with([
    'instancia finalizada' => [fn ($caso) => $caso->instancia->update(['estado' => InstanciaStatus::Finalizada]), 'ha finalizado'],
    'sorteo inactivo' => [fn ($caso) => $caso->sorteo->update(['is_active' => false]), 'no está activo'],
    'fecha futura' => [fn ($caso) => $caso->instancia->update(['fecha_ejecucion' => now()->addDays(2)]), 'programada'],
    'importación en proceso' => [fn ($caso) => ImportLog::create(['sorteo_id' => $caso->sorteo->id, 'file_name' => 'x.csv', 'status' => 'procesando']), 'procesando'],
    'padrón más nuevo' => [fn ($caso) => crearImport($caso->sorteo, ['9'], 'nuevo'), 'padrón anterior'],
    'sin participantes' => [fn ($caso) => $caso->instancia->participantesSorteo()->delete(), 'No hay participantes'],
    'sin premios' => [fn ($caso) => $caso->instancia->premiosInstancia()->delete(), 'No hay más premios'],
]);

it('tells the screens which design and sound to use', function () {
    pantalla()->assertJsonPath('pantalla', ['diseno' => 'clasico', 'sonido' => true]);

    AjustesPantalla::factory()->create(['diseno' => DisenoPantalla::NavidadEsferas, 'sonido' => false]);
    pantalla()->assertJsonPath('pantalla', ['diseno' => 'navidad-esferas', 'sonido' => false]);

    $this->caso->sorteo->update(['diseno' => DisenoPantalla::NavidadRegalo]);
    pantalla()->assertJsonPath('pantalla.diseno', 'navidad-regalo');
});

it('sends the design even without an active sorteo', function () {
    $this->caso->sorteo->update(['is_active' => false]);

    pantalla()
        ->assertJsonPath('sorteo', null)
        ->assertJsonPath('pantalla', ['diseno' => 'clasico', 'sonido' => true]);
});

it('sends any design to the screens', function (DisenoPantalla $diseno) {
    $this->caso->sorteo->update(['diseno' => null]);
    AjustesPantalla::factory()->create(['diseno' => $diseno]);

    pantalla()->assertJsonPath('pantalla.diseno', $diseno->value);
})->with(fn () => DisenoPantalla::cases());

it('shows the point of sale, its locality and no personal data for a ticket winner', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000777']]);
    TicketPoceada::query()->update(['localidad' => 'VILLA ANGELA']);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    fijarIndiceSorteado(0);

    $inicio = iniciarEnVivo($diaria);
    terminarEnVivo($diaria, $inicio['turno'])->assertOk();

    $ganador = pantalla()->json('en_vivo.ganador');

    expect($ganador['carton_number'])->toBe('000000000000000777')
        ->and($ganador['modalidad'])->toBe('poceada')
        ->and($ganador['punto_venta'])->toBe('Zona 1 · Agencia 002 · Subagencia 04')
        ->and($ganador['localidad'])->toBe('VILLA ANGELA')
        ->and(array_keys($ganador))->toBe(['carton_number', 'premio', 'posicion_sorteo', 'total_ganadores', 'timestamp', 'modalidad', 'punto_venta', 'localidad']);
});

it('tells the screens the modalidad of the active sorteo', function () {
    $sorteo = sorteoPoceada();

    pantalla()->assertJsonPath('sorteo.modalidad', 'poceada')->assertJsonPath('sorteo.id', $sorteo->id);
});

it('names the instance being drawn during the countdown and with the winner', function () {
    $inicio = iniciarEnVivo($this->instancia);

    expect(pantalla()->json('en_vivo.instancia_nombre'))->toBe($this->instancia->nombre);

    terminarEnVivo($this->instancia, $inicio['turno'])->assertOk();

    expect(pantalla()->json('en_vivo.instancia_nombre'))->toBe($this->instancia->nombre);
});
