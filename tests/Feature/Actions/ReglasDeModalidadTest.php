<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\SorteoAudit;

it('returns the latest import as origin for a padron sorteo', function () {
    $caso = crearSorteo();

    expect(ReglasDeModalidad::verificarOrigen($caso->instancia, $caso->sorteo))->toBe(['import_log_id' => $caso->import->id]);
});

it('excludes the winners of the whole sorteo in padron', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);
    $otraInstancia = InstanciaSorteo::create([
        'sorteo_id' => $caso->sorteo->id,
        'nombre' => 'Otra instancia',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    $premioDeOtraInstancia = PremioInstancia::create([
        'instancia_sorteo_id' => $otraInstancia->id,
        'premio_id' => $caso->premios[0]->premio_id,
        'posicion' => 1,
        'cantidad' => 1,
    ]);
    Ganador::create([
        'instancia_sorteo_id' => $otraInstancia->id,
        'carton_number' => '1001',
        'premio_instancia_id' => $premioDeOtraInstancia->id,
        'winning_position' => 1,
        'inscripto_id' => Inscripto::where('sorteo_id', $caso->sorteo->id)->where('carton_number', '1001')->value('id'),
    ]);

    $otroSorteo = crearSorteo(cartones: ['1002']);
    CleanParticipantesAction::execute($otroSorteo->instancia->id);
    sortear($otroSorteo->instancia);

    expect(ReglasDeModalidad::cartonesExcluidos($caso->instancia, $caso->sorteo)->all())->toBe(['1001']);
});

it('keeps the padron audit keys', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);

    sortear($caso->instancia);

    expect(SorteoAudit::sole()->snapshot_data)->toHaveKeys(['import_log_id', 'pool_sha256', 'random_index_selected', 'modalidad']);
});
