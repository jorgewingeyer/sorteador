<?php

use App\Enums\ImportStatus;
use App\Jobs\ProcessCsvChunk;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
});

it('queues the import and leaves it in process', function () {
    Queue::fake();
    $file = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\nJuan,111,1\nMaria,222,2\n");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $this->sorteo->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('participantes', ['sorteo_id' => $this->sorteo->id]));

    Queue::assertPushed(ProcessCsvChunk::class, 1);
    expect(ImportLog::sole()->status)->toBe(ImportStatus::Procesando)
        ->and(Inscripto::count())->toBe(0);
});

it('reports an error when the csv has no rows', function () {
    $file = UploadedFile::fake()->createWithContent('vacio.csv', "Nombre,DNI,Nro. Carton\n");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $this->sorteo->id])
        ->assertSessionHasErrors('file');

    expect(ImportLog::sole()->status)->toBe(ImportStatus::Fallida);
});

it('rejects a sorteo that does not exist', function () {
    Queue::fake();
    $file = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\nJuan,111,1\n");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => 999])
        ->assertSessionHasErrors('sorteo_id');

    Queue::assertNothingPushed();
});

it('tells the user why participants cannot be cleaned while the import is unfinished', function () {
    $instancia = InstanciaSorteo::create(['sorteo_id' => $this->sorteo->id, 'nombre' => 'Instancia 1', 'fecha_ejecucion' => now()]);
    ImportLog::create(['sorteo_id' => $this->sorteo->id, 'file_name' => 'padron.csv', 'total_rows' => 10, 'status' => ImportStatus::Procesando]);

    $this->post(route('instancias.clean', $instancia))->assertSessionHasErrors('error');

    expect(session('errors')->first('error'))->toContain('todavía se está procesando');
});
