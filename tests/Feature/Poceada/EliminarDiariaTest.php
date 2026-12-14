<?php

use App\Actions\Instancia\EliminarDiaria;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Sorteo\DetalleSorteo;
use App\Actions\Sorteo\ResetearGanadores;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\RegistroAccion;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/**
 * Número de ticket de 18 cifras, con ceros a la izquierda.
 */
function ticketParaEliminar(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Sube y confirma una carga con su desglose por fecha: arma las listas que correspondan.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function confirmarCargaParaEliminar(Sorteo $sorteo, array $ticketsPorFecha): void
{
    $carga = cargaPoceada($sorteo, $ticketsPorFecha, ImportStatus::PorConfirmar);
    $carga->update(['resumen' => ['por_fecha' => array_map('count', $ticketsPorFecha)], 'sha256' => hash('sha256', "carga {$carga->id}")]);

    ConfirmarImportacionPoceada::execute($carga->refresh());
}

/**
 * Lo que el panel dice de la instancia.
 *
 * @return array<string, mixed>
 */
function enElPanel(Sorteo $sorteo, InstanciaSorteo $instancia): array
{
    return collect(DetalleSorteo::execute($sorteo)['instancias'])->firstWhere('id', $instancia->id);
}

it('deletes a pending daily without winners and goes back to the sorteo', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    expect(enElPanel($sorteo, $diaria)['se_puede_eliminar'])->toBeTrue();

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sorteo.show', $sorteo))
        ->assertSessionHas('status', 'Diaria eliminada correctamente.');

    expect(InstanciaSorteo::query()->whereKey($diaria->id)->exists())->toBeFalse();
});

it('removes the prizes and the list of the daily but keeps the prize catalog and the tickets', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13', [1, 2]);
    confirmarCargaParaEliminar($sorteo, ['2026-12-13' => [ticketParaEliminar(1), ticketParaEliminar(2)]]);
    $premios = PremioInstancia::where('instancia_sorteo_id', $diaria->id)->pluck('premio_id');

    expect(ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->count())->toBe(2)
        ->and($premios)->toHaveCount(2);

    EliminarDiaria::execute($diaria);

    expect(PremioInstancia::where('instancia_sorteo_id', $diaria->id)->exists())->toBeFalse()
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $diaria->id)->exists())->toBeFalse()
        ->and(Premio::whereKey($premios)->count())->toBe(2)
        ->and(DB::table('tickets_poceada')->where('sorteo_id', $sorteo->id)->count())->toBe(2);
});

it('refuses to delete a daily that cannot be deleted', function (Closure $preparar, string $motivo) {
    $sorteo = sorteoPoceada();
    $instancia = $preparar($sorteo);

    expect(enElPanel($instancia->sorteo, $instancia)['se_puede_eliminar'])->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $instancia))
        ->assertSessionHasErrors(['error' => $motivo]);

    expect(InstanciaSorteo::query()->whereKey($instancia->id)->exists())->toBeTrue();
})->with([
    'la final' => [fn (Sorteo $sorteo) => finalPoceada($sorteo), EliminarDiaria::SOLO_DIARIAS],
    'una instancia de padrón' => [fn () => crearSorteo()->instancia, EliminarDiaria::SOLO_DIARIAS],
    'una diaria finalizada' => [function (Sorteo $sorteo) {
        $diaria = diariaPoceada($sorteo, '2026-12-13');
        InstanciaSorteo::query()->whereKey($diaria->id)->update(['estado' => InstanciaStatus::Finalizada]);

        return $diaria;
    }, EliminarDiaria::FINALIZADA],
    'una diaria con ganadores' => [function (Sorteo $sorteo) {
        $diaria = diariaPoceada($sorteo, '2026-12-13', [2]);
        confirmarCargaParaEliminar($sorteo, ['2026-12-13' => [ticketParaEliminar(1), ticketParaEliminar(2)]]);
        sortear($diaria);

        return $diaria->refresh();
    }, EliminarDiaria::CON_GANADORES],
    'una diaria con auditoría tras resetear los ganadores' => [function (Sorteo $sorteo) {
        $diaria = diariaPoceada($sorteo, '2026-12-13');
        confirmarCargaParaEliminar($sorteo, ['2026-12-13' => [ticketParaEliminar(1)]]);
        sortear($diaria);
        ResetearGanadores::execute($sorteo->id, 'Sorteo de prueba');

        return $diaria->refresh();
    }, EliminarDiaria::CON_AUDITORIA],
]);

it('keeps the audit of a daily whose winners were reset', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    confirmarCargaParaEliminar($sorteo, ['2026-12-13' => [ticketParaEliminar(1)]]);
    sortear($diaria);
    ResetearGanadores::execute($sorteo->id, 'Sorteo de prueba');

    expect($diaria->refresh()->estado)->toBe(InstanciaStatus::Pendiente)
        ->and(Ganador::where('instancia_sorteo_id', $diaria->id)->exists())->toBeFalse()
        ->and(fn () => EliminarDiaria::execute($diaria))->toThrow(ValidationException::class, EliminarDiaria::CON_AUDITORIA)
        ->and(SorteoAudit::where('instancia_sorteo_id', $diaria->id)->count())->toBe(1);
});

it('refuses to delete a daily while a draw of the sorteo is in progress', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    $otra = diariaPoceada($sorteo, '2026-12-14');
    $turno = TurnoDeSorteo::tomar($otra);

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria))
        ->assertSessionHasErrors(['error' => EliminarDiaria::SORTEO_EN_CURSO]);

    expect(InstanciaSorteo::query()->whereKey($diaria->id)->exists())->toBeTrue()
        ->and(enElPanel($sorteo, $diaria)['se_puede_eliminar'])->toBeTrue();

    TurnoDeSorteo::liberar($otra, $turno);
    EliminarDiaria::execute($diaria);

    expect(InstanciaSorteo::query()->whereKey($diaria->id)->exists())->toBeFalse();
});

it('does not let a guest delete a daily', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    $this->delete(route('instancias.destroy', $diaria))->assertRedirect(route('login'));

    expect(InstanciaSorteo::query()->whereKey($diaria->id)->exists())->toBeTrue();
});

it('outdates the final, clears its sale dates and queues the lists', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-14');
    $final = finalPoceada($sorteo);
    $final->update(['lista_armada_en' => now(), 'lista_error' => 'No se pudo preparar la lista.', 'lista_fechas_de_venta' => ['2026-12-13', '2026-12-14']]);

    EliminarDiaria::execute($diaria);

    expect($final->refresh()->lista_armada_en)->toBeNull()
        ->and($final->lista_error)->toBeNull()
        ->and($final->lista_fechas_de_venta)->toBeNull();
    Queue::assertPushed(PrepararListasDeSorteo::class, fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null);
});

it('lets the final be built and drawn without the tickets of the deleted daily', function () {
    $sorteo = sorteoPoceada();
    $diaria13 = diariaPoceada($sorteo, '2026-12-13');
    $diaria14 = diariaPoceada($sorteo, '2026-12-14');
    $final = finalPoceada($sorteo);
    confirmarCargaParaEliminar($sorteo, [
        '2026-12-13' => [ticketParaEliminar(1)],
        '2026-12-14' => [ticketParaEliminar(2)],
    ]);
    sortear($diaria13);

    expect(enElPanel($sorteo, $final)['paso'])->toBe('diarias_pendientes')
        ->and($final->refresh()->lista_armada_en)->toBeNull();

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria14))
        ->assertSessionHasNoErrors();

    expect($final->refresh()->lista_fechas_de_venta)->toBe(['2026-12-13'])
        ->and(ParticipanteSorteo::where('instancia_sorteo_id', $final->id)->pluck('carton_number')->all())->toBe([ticketParaEliminar(1)])
        ->and(ParticipanteSorteo::where('carton_number', ticketParaEliminar(2))->exists())->toBeFalse()
        ->and(sortear($final)['carton_number'])->toBe(ticketParaEliminar(1))
        ->and(SorteoAudit::latest('id')->first()->snapshot_data['fechas_de_venta'])->toBe(['2026-12-13']);
});

it('locks the pending instances and the daily before the sorteo when deleting', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $terminada = diariaPoceada($sorteo, '2026-12-12');
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    finalPoceada($sorteo);
    InstanciaSorteo::query()->whereKey($terminada->id)->update(['estado' => InstanciaStatus::Finalizada]);

    DB::enableQueryLog();
    EliminarDiaria::execute($diaria);
    $consultas = collect(DB::getQueryLog())->values();
    DB::disableQueryLog();

    $instancias = $consultas->search(fn (array $consulta): bool => str_contains($consulta['query'], 'from "instancias_sorteo"') && str_contains($consulta['query'], '"estado" = ?'));
    $sorteoLock = $consultas->search(fn (array $consulta, int $indice): bool => $indice > $instancias && str_contains($consulta['query'], 'from "sorteos"'));
    $primeraEscritura = $consultas->search(fn (array $consulta): bool => str_starts_with($consulta['query'], 'delete ') || str_starts_with($consulta['query'], 'update '));

    expect($instancias)->toBeInt()
        ->and($consultas[$instancias]['query'])->toContain('or "id" = ?')
        ->and($consultas[$instancias]['query'])->toContain('order by "id" asc')
        ->and($consultas[$instancias]['bindings'])->toContain($diaria->id)
        ->and($sorteoLock)->toBeGreaterThan($instancias)
        ->and($primeraEscritura)->toBeGreaterThan($sorteoLock);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$instancias]['query'])->toEndWith('for update')
            ->and($consultas[$sorteoLock]['query'])->toEndWith('for update');
    }
});

it('returns not found for a daily that no longer exists', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');
    EliminarDiaria::execute($diaria);

    $this->actingAs(User::factory()->create())
        ->delete(route('instancias.destroy', $diaria->id))
        ->assertNotFound();
});

it('records in the database who deleted the daily and its data', function () {
    $this->actingAs($operador = User::factory()->create());
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-13');

    EliminarDiaria::execute($diaria);

    $registro = RegistroAccion::sole();

    expect($registro->tipo)->toBe(RegistroAccion::DIARIA_ELIMINADA)
        ->and($registro->user_id)->toBe($operador->id)
        ->and($registro->sorteo_id)->toBe($sorteo->id)
        ->and($registro->instancia_sorteo_id)->toBeNull()
        ->and($registro->detalle)->toMatchArray(['instancia_id' => $diaria->id, 'nombre' => 'Sorteo diario 2026-12-13', 'fecha_venta' => '2026-12-13']);
});
