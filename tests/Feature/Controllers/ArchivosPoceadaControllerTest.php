<?php

use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Http\Requests\Poceada\ImportarArchivoRequest;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function cargaPoceadaPorConfirmar(Sorteo $sorteo): ImportLog
{
    return cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']], ImportStatus::PorConfirmar);
}

it('uploads a Poceada file', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();

    $this->post(route('sorteo.poceada.importar', $sorteo), ['file' => archivoPoceada([lineaPoceada()])])
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('status', 'Archivo recibido: se está procesando.');

    $import = ImportLog::where('sorteo_id', $sorteo->id)->sole();
    expect($import->status)->toBe(ImportStatus::PorConfirmar);
    Storage::disk('local')->assertExists($import->archivo);
});

it('uploads a Poceada file compressed by the browser', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    $contenido = lineaPoceada()."\r\n";

    $ruta = tempnam(sys_get_temp_dir(), 'poceada');
    file_put_contents($ruta, gzencode($contenido));
    $archivo = new UploadedFile($ruta, 'AQP.txt', null, null, true);

    expect($archivo->getMimeType())->toBeIn(['application/gzip', 'application/x-gzip']);

    $this->post(route('sorteo.poceada.importar', $sorteo), ['file' => $archivo])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $import = ImportLog::where('sorteo_id', $sorteo->id)->sole();
    expect($import->status)->toBe(ImportStatus::PorConfirmar)
        ->and($import->file_size)->toBe(strlen($contenido))
        ->and(Storage::disk('local')->get($import->archivo))->toBe($contenido);
});

it('requires a file to upload', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), [])
        ->assertSessionHasErrors(['file' => 'El archivo es requerido.']);
});

it('asks for a file when something else is sent', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), ['file' => 'no es un archivo'])
        ->assertSessionHasErrors(['file' => 'Debes subir un archivo válido.']);
});

it('rejects a file that is not text', function () {
    $this->actingAs(User::factory()->create());
    $archivo = UploadedFile::fake()->createWithContent('x.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), ['file' => $archivo])
        ->assertSessionHasErrors('file');
});

it('allows Poceada files of up to 300 MB, or less if PHP accepts less', function () {
    expect(ImportarArchivoRequest::MAX_UPLOAD_KB)->toBe(300 * 1024)
        ->and(ImportarArchivoRequest::maxUploadKb())->toBe(min(300 * 1024, intdiv(UploadedFile::getMaxFilesize(), 1024)));
});

it('rejects a Poceada file larger than the limit', function () {
    $this->actingAs(User::factory()->create());
    $maximoKb = ImportarArchivoRequest::maxUploadKb();
    $archivo = UploadedFile::fake()->createWithContent('AQP.txt', lineaPoceada()."\r\n")->size($maximoKb + 1);

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), ['file' => $archivo])
        ->assertSessionHasErrors(['file' => 'El archivo no debe superar los '.intdiv($maximoKb, 1024).' MB.']);

    expect(ImportLog::count())->toBe(0);
});

it('accepts a Poceada file larger than 100 MB', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = sorteoPoceada();
    $archivo = UploadedFile::fake()->createWithContent('AQP.txt', lineaPoceada()."\r\n")->size(180 * 1024);

    $this->post(route('sorteo.poceada.importar', $sorteo), ['file' => $archivo])
        ->assertSessionHasNoErrors();

    expect(ImportLog::where('sorteo_id', $sorteo->id)->sole()->status)->toBe(ImportStatus::PorConfirmar);
})->skip(fn (): bool => UploadedFile::getMaxFilesize() < 180 * 1024 * 1024, 'PHP no acepta archivos de 180 MB en este entorno (upload_max_filesize).');

it('does not upload a Poceada file to a padron sorteo', function () {
    $this->actingAs(User::factory()->create());
    $sorteo = Sorteo::create(['nombre' => 'Padron', 'instancias_por_sorteo' => 1, 'is_active' => true]);

    $this->post(route('sorteo.poceada.importar', $sorteo), ['file' => archivoPoceada([lineaPoceada()])])
        ->assertSessionHasErrors('file');

    expect(ImportLog::count())->toBe(0);
});

it('requires authentication for the Poceada routes', function () {
    $sorteo = sorteoPoceada();
    $carga = cargaPoceadaPorConfirmar($sorteo);

    $this->post(route('sorteo.poceada.importar', $sorteo))->assertRedirect(route('login'));
    $this->post(route('importaciones.confirmar', $carga))->assertRedirect(route('login'));
    $this->post(route('importaciones.descartar', $carga))->assertRedirect(route('login'));
});

it('confirms an import', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaPoceadaPorConfirmar(sorteoPoceada());

    $this->post(route('importaciones.confirmar', $carga), ['diarias_sorteadas' => []])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Archivo confirmado.');

    expect($carga->fresh()->status)->toBe(ImportStatus::Completada);
});

it('shows the validation message when confirming twice', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaPoceadaPorConfirmar(sorteoPoceada());

    $this->post(route('importaciones.confirmar', $carga), ['diarias_sorteadas' => []])->assertSessionHasNoErrors();
    $this->post(route('importaciones.confirmar', $carga), ['diarias_sorteadas' => []])->assertSessionHasErrors('error');
});

/**
 * Carga por confirmar con un ticket de la diaria del 21/12, ya sorteada, y otro del 22/12.
 */
function cargaConDiariaSorteada(): ImportLog
{
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    diariaPoceada($sorteo, '2026-12-22');
    InstanciaSorteo::query()->whereKey($diaria21->id)->update(['estado' => InstanciaStatus::Finalizada]);
    $carga = cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001'], '2026-12-22' => ['000000000000000002']], ImportStatus::PorConfirmar);
    $carga->update(['resumen' => ['por_fecha' => ['2026-12-21' => 1, '2026-12-22' => 1]]]);

    return $carga;
}

it('asks what to do with the tickets of a drawn daily before confirming', function (array $datos, string $campo) {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaConDiariaSorteada();

    $this->post(route('importaciones.confirmar', $carga), $datos)->assertSessionHasErrors($campo);

    expect($carga->fresh()->status)->toBe(ImportStatus::PorConfirmar);
})->with([
    'sin decir qué diarias vio sorteadas' => [[], 'diarias_sorteadas'],
    'sin elegir' => [['diarias_sorteadas' => ['2026-12-21']], 'tickets_de_diarias_sorteadas'],
    'con una elección desconocida' => [['diarias_sorteadas' => ['2026-12-21'], 'tickets_de_diarias_sorteadas' => 'otra'], 'tickets_de_diarias_sorteadas'],
]);

it('confirms an import sending the tickets of a drawn daily only to the final', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaConDiariaSorteada();

    $this->post(route('importaciones.confirmar', $carga), ['diarias_sorteadas' => ['2026-12-21'], 'tickets_de_diarias_sorteadas' => 'final'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Archivo confirmado.');

    expect($carga->fresh()->fechas_descartadas)->toBeNull()
        ->and($carga->tickets()->count())->toBe(2);
});

it('confirms an import discarding the tickets of a drawn daily', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaConDiariaSorteada();

    $this->post(route('importaciones.confirmar', $carga), ['diarias_sorteadas' => ['2026-12-21'], 'tickets_de_diarias_sorteadas' => 'descartar'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Archivo confirmado, sin los tickets de diarias ya sorteadas.');

    expect($carga->fresh()->fechas_descartadas)->toBe(['2026-12-21'])
        ->and($carga->tickets()->pluck('id_ticket')->all())->toBe(['000000000000000002']);
});

it('discards an import', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaPoceadaPorConfirmar(sorteoPoceada());

    $this->post(route('importaciones.descartar', $carga))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Archivo descartado.');

    expect($carga->fresh()->status)->not->toBe(ImportStatus::PorConfirmar);
});

it('answers not found when confirming or discarding a padron import', function (string $ruta) {
    $this->actingAs(User::factory()->create());
    $sorteo = Sorteo::create(['nombre' => 'Padron', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    $carga = ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'p.csv', 'total_rows' => 1, 'status' => ImportStatus::Completada]);

    $this->post(route($ruta, $carga))->assertNotFound();
})->with(['importaciones.confirmar', 'importaciones.descartar']);
