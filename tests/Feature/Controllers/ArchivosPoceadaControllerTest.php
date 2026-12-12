<?php

use App\Enums\ImportStatus;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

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

    expect(ImportLog::where('sorteo_id', $sorteo->id)->sole()->status)->toBe(ImportStatus::PorConfirmar);
});

it('requires a file to upload', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), [])
        ->assertSessionHasErrors(['file' => 'El archivo es requerido.']);
});

it('rejects a file that is not text', function () {
    $this->actingAs(User::factory()->create());
    $ruta = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($ruta, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $archivo = new Illuminate\Http\UploadedFile($ruta, 'x.png', 'image/png', null, true);

    $this->post(route('sorteo.poceada.importar', sorteoPoceada()), ['file' => $archivo])
        ->assertSessionHasErrors('file');
});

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

    $this->post(route('importaciones.confirmar', $carga))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Archivo confirmado.');

    expect($carga->fresh()->status)->toBe(ImportStatus::Completada);
});

it('shows the validation message when confirming twice', function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
    $carga = cargaPoceadaPorConfirmar(sorteoPoceada());

    $this->post(route('importaciones.confirmar', $carga))->assertSessionHasNoErrors();
    $this->post(route('importaciones.confirmar', $carga))->assertSessionHasErrors('error');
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
