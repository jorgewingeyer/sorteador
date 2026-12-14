<?php

use App\Actions\Instancia\AddPremioToInstancia;
use App\Actions\Instancia\CerrarInstancia;
use App\Actions\Instancia\EliminarDiaria;
use App\Actions\Instancia\RemovePremioFromInstancia;
use App\Actions\Instancia\UpdateInstancia;
use App\Actions\Participantes\ImportParticipantesFromCSV;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Actions\Sorteo\ResetearGanadores;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Actions\Sorteo\ToggleSorteoStatus;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Actions\Sorteo\UpdateSorteo;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Queue::fake();
    Storage::fake('local');
});

/**
 * Lo que hay que mirar después de rechazar la acción para saber que no cambió nada.
 */
function fotoDelSorteo(Sorteo $sorteo): array
{
    return [
        'sorteo' => Sorteo::query()->whereKey($sorteo->id)->first(['nombre', 'modalidad', 'is_active'])?->toArray(),
        'instancias' => InstanciaSorteo::query()->where('sorteo_id', $sorteo->id)->orderBy('id')->get(['id', 'nombre', 'estado', 'fecha_venta', 'lista_armada_en'])->toArray(),
        'premios' => PremioInstancia::query()->orderBy('id')->get(['id', 'posicion', 'cantidad'])->toArray(),
        'cargas' => ImportLog::query()->where('sorteo_id', $sorteo->id)->orderBy('id')->get(['id', 'status'])->toArray(),
    ];
}

it('rejects every change to what a draw uses while that sorteo is drawing', function (Closure $preparar) {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $accion = $preparar($sorteo, $diaria);
    expect(TurnoDeSorteo::tomar($diaria))->not->toBeNull();
    $antes = fotoDelSorteo($sorteo);

    expect($accion)->toThrow(ValidationException::class, ExigirSinSorteoEnCurso::SORTEO_EN_CURSO)
        ->and(fotoDelSorteo($sorteo))->toBe($antes);
})->with([
    'asignar un premio' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => AddPremioToInstancia::execute($diaria, Premio::create(['nombre' => 'Otro'])->id, 2),
    'quitar un premio' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => RemovePremioFromInstancia::execute($diaria, $diaria->premiosInstancia()->sole()->premio_id, 1),
    'editar la instancia' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => UpdateInstancia::execute($diaria, ['nombre' => 'Otro nombre', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21']),
    'crear una instancia' => fn (Sorteo $sorteo) => fn () => StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, 'nombre' => 'Nueva', 'fecha_ejecucion' => '2026-12-23T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-22']),
    'eliminar una diaria' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => EliminarDiaria::execute($diaria),
    'desactivar el sorteo' => fn (Sorteo $sorteo) => fn () => ToggleSorteoStatus::execute($sorteo, false),
    'activar otro sorteo' => fn (Sorteo $sorteo) => fn () => ToggleSorteoStatus::execute(Sorteo::create(['nombre' => 'Otro', 'instancias_por_sorteo' => 1, 'is_active' => false]), true),
    'cambiar la modalidad' => fn (Sorteo $sorteo) => fn () => UpdateSorteo::execute($sorteo, ['nombre' => $sorteo->nombre, 'modalidad' => 'padron']),
    'preparar la lista' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => ReglasDeModalidad::armarLista($diaria->refresh()),
    'subir un archivo' => fn (Sorteo $sorteo) => fn () => ImportarArchivoPoceada::execute(archivoPoceada([lineaPoceada()]), $sorteo),
    'confirmar un archivo' => function (Sorteo $sorteo) {
        $carga = cargaPoceada($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

        return fn () => ConfirmarImportacionPoceada::execute($carga);
    },
    'descartar un archivo' => function (Sorteo $sorteo) {
        $carga = cargaPoceada($sorteo, ['2026-12-21' => ['1']], ImportStatus::PorConfirmar);

        return fn () => DescartarImportacionPoceada::execute($carga);
    },
    'resetear los ganadores' => fn (Sorteo $sorteo) => fn () => ResetearGanadores::execute($sorteo->id, 'Motivo de prueba'),
    'cerrar la instancia' => fn (Sorteo $sorteo, InstanciaSorteo $diaria) => fn () => CerrarInstancia::execute($diaria, 'Motivo de prueba'),
]);

it('rejects importing a padron while that sorteo is drawing', function () {
    $caso = crearSorteo();
    TurnoDeSorteo::tomar($caso->instancia);
    $archivo = UploadedFile::fake()->createWithContent('padron.csv', "dni,nombre,carton\n1,Ana,2001\n");

    expect(fn () => ImportParticipantesFromCSV::execute($archivo, $caso->sorteo->id))
        ->toThrow(ValidationException::class, ExigirSinSorteoEnCurso::SORTEO_EN_CURSO)
        ->and(ImportLog::query()->where('sorteo_id', $caso->sorteo->id)->count())->toBe(1);
});

it('lets changes to other sorteos go through while one is drawing', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $otro = sorteoPoceada();
    $otraDiaria = diariaPoceada($otro, '2026-12-21');
    TurnoDeSorteo::tomar($diaria);

    AddPremioToInstancia::execute($otraDiaria, Premio::create(['nombre' => 'Otro'])->id, 2);
    StoreInstanciaSorteo::execute(['sorteo_id' => $otro->id, 'nombre' => 'Nueva', 'fecha_ejecucion' => '2026-12-23T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-22']);

    expect($otraDiaria->premiosInstancia()->count())->toBe(2)
        ->and($otro->instancias()->count())->toBe(2);
});

it('lets the changes through again once the draw is over', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $turno = TurnoDeSorteo::tomar($diaria);
    TurnoDeSorteo::liberar($diaria, $turno);

    AddPremioToInstancia::execute($diaria, Premio::create(['nombre' => 'Otro'])->id, 2);

    expect($diaria->premiosInstancia()->count())->toBe(2);
});
