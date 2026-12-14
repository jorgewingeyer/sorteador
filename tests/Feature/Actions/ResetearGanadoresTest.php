<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Enums\InstanciaStatus;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\ParticipanteSorteo;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

/**
 * @param  array<string, mixed>  $datos
 */
function pedirReseteo(Sorteo $sorteo, array $datos = []): TestResponse
{
    return test()->postJson(route('sorteo.resetear'), [
        'sorteo_id' => $sorteo->id,
        'confirmacion' => $sorteo->nombre,
        'motivo' => 'Sorteo realizado por error',
        ...$datos,
    ]);
}

beforeEach(function () {
    $this->operador = User::factory()->create();
    $this->actingAs($this->operador);
    $this->caso = crearSorteo();
    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);
});

it('reopens the instance so it can be drawn again', function () {
    pedirReseteo($this->caso->sorteo)
        ->assertOk()
        ->assertJson(['ganadores_reseteados' => 1, 'auditorias_anuladas' => 1]);

    expect(Ganador::count())->toBe(0)
        ->and($this->caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(ParticipanteSorteo::count())->toBe(0);

    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);

    expect(Ganador::count())->toBe(1);
});

it('records who reset the winners, why, each deleted winner and each annulled audit', function () {
    $ganador = Ganador::sole();
    $auditoria = SorteoAudit::sole();

    $respuesta = pedirReseteo($this->caso->sorteo, ['motivo' => 'Se sorteó la instancia equivocada'])->assertOk();

    $registro = RegistroAccion::sole();

    expect($respuesta->json('registro_id'))->toBe($registro->id)
        ->and($registro->tipo)->toBe(RegistroAccion::RESETEO_DE_GANADORES)
        ->and($registro->user_id)->toBe($this->operador->id)
        ->and($registro->sorteo_id)->toBe($this->caso->sorteo->id)
        ->and($registro->motivo)->toBe('Se sorteó la instancia equivocada')
        ->and($registro->detalle['ganadores'])->toHaveCount(1)
        ->and($registro->detalle['ganadores'][0])->toMatchArray([
            'id' => $ganador->id,
            'instancia_sorteo_id' => $this->caso->instancia->id,
            'carton_number' => $ganador->carton_number,
            'inscripto_id' => $ganador->inscripto_id,
        ])
        ->and($registro->detalle['auditorias_anuladas'][0]['id'])->toBe($auditoria->id)
        ->and($registro->detalle['instancias_reabiertas'][0]['id'])->toBe($this->caso->instancia->id);

    // La auditoría se conserva, marcada como anulada por ese registro
    $auditoria->refresh();

    expect($auditoria->estaAnulada())->toBeTrue()
        ->and($auditoria->anulada_por_accion_id)->toBe($registro->id)
        ->and($auditoria->winning_carton_number)->toBe($ganador->carton_number);
});

it('does not annul again the audits of an earlier reset', function () {
    pedirReseteo($this->caso->sorteo)->assertOk();
    $primerRegistro = RegistroAccion::sole();

    CleanParticipantesAction::execute($this->caso->instancia->id);
    sortear($this->caso->instancia);
    pedirReseteo($this->caso->sorteo)->assertOk()->assertJson(['auditorias_anuladas' => 1]);

    expect(SorteoAudit::where('anulada_por_accion_id', $primerRegistro->id)->count())->toBe(1)
        ->and(SorteoAudit::whereNull('anulada_en')->count())->toBe(0);
});

it('keeps the winners when a prize was already delivered', function () {
    EntregaPremio::create(['ganador_id' => Ganador::sole()->id]);

    pedirReseteo($this->caso->sorteo)
        ->assertBadRequest()
        ->assertJsonPath('error', fn (string $error) => str_contains($error, 'entregados'));

    expect(Ganador::count())->toBe(1)
        ->and(EntregaPremio::count())->toBe(1)
        ->and(RegistroAccion::count())->toBe(0)
        ->and($this->caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
});

it('does not touch other sorteos', function () {
    $otro = crearSorteo();
    CleanParticipantesAction::execute($otro->instancia->id);
    sortear($otro->instancia);

    pedirReseteo($this->caso->sorteo)->assertOk();

    expect(Ganador::sole()->instancia_sorteo_id)->toBe($otro->instancia->id)
        ->and($otro->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada)
        ->and(SorteoAudit::where('instancia_sorteo_id', $otro->instancia->id)->whereNull('anulada_en')->count())->toBe(1);
});

it('rejects an invalid or missing sorteo instead of resetting everything', function (array $datos) {
    $this->postJson(route('sorteo.resetear'), [...$datos, 'confirmacion' => 'x', 'motivo' => 'Motivo de prueba'])->assertUnprocessable();

    expect(Ganador::count())->toBe(1);
})->with([
    'cero' => [['sorteo_id' => 0]],
    'inexistente' => [['sorteo_id' => 999]],
    'texto' => [['sorteo_id' => 'todos']],
    'todos los visibles (null)' => [['sorteo_id' => null]],
    'sin sorteo_id' => [[]],
]);

it('requires the exact name of the sorteo and a reason', function (array $datos, string $campo) {
    pedirReseteo($this->caso->sorteo, $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);

    expect(Ganador::count())->toBe(1)
        ->and(RegistroAccion::count())->toBe(0);
})->with([
    'sin confirmación' => [['confirmacion' => ''], 'confirmacion'],
    'otro nombre' => [['confirmacion' => 'Otro sorteo'], 'confirmacion'],
    'sin motivo' => [['motivo' => ''], 'motivo'],
    'motivo muy corto' => [['motivo' => 'no'], 'motivo'],
]);

it('accepts the name with surrounding spaces', function () {
    pedirReseteo($this->caso->sorteo, ['confirmacion' => "  {$this->caso->sorteo->nombre} "])->assertOk();

    expect(Ganador::count())->toBe(0);
});

it('rejects the reset while a draw is in progress', function () {
    Cache::add("sorteo:turno:{$this->caso->sorteo->id}", 'turno', 10);

    pedirReseteo($this->caso->sorteo)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['error' => ExigirSinSorteoEnCurso::SORTEO_EN_CURSO]);

    expect(Ganador::count())->toBe(1)
        ->and(RegistroAccion::count())->toBe(0);
});

it('reopens a Poceada daily and rebuilds its list from the confirmed tickets', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001', '000000000000000002', '000000000000000003']]);
    $carga->update(['resumen' => ['por_fecha' => ['2026-12-21' => 3]], 'sha256' => hash('sha256', 'carga')]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    ArmarListaPoceada::execute($diaria->id);
    sortear($diaria);
    expect($diaria->refresh()->estado)->toBe(InstanciaStatus::Finalizada);

    pedirReseteo($sorteo)->assertOk();

    expect(Ganador::where('instancia_sorteo_id', $diaria->id)->count())->toBe(0)
        ->and($diaria->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and($diaria->lista_armada_en)->not->toBeNull()
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->count())->toBe(3)
        ->and(RegistroAccion::sole()->detalle['modalidad'])->toBe('poceada');
});

it('does nothing and records nothing when the sorteo has no winners', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_error' => 'No se pudo preparar la lista.']);

    pedirReseteo($sorteo)
        ->assertOk()
        ->assertJson(['ganadores_reseteados' => 0, 'message' => 'No hay ganadores para resetear en el sorteo seleccionado.']);

    expect($diaria->refresh()->lista_error)->toBe('No se pudo preparar la lista.')
        ->and(RegistroAccion::count())->toBe(0);
});
