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
use Inertia\Testing\AssertableInertia;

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

it('rejects a sorteo that does not exist', function (mixed $sorteoId) {
    Queue::fake();
    $file = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\nJuan,111,1\n");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $sorteoId])
        ->assertSessionHasErrors('sorteo_id');

    Queue::assertNothingPushed();
})->with([
    'id inexistente' => [999],
    'id que no es un número' => ['abc'],
]);

it('rejects a Poceada sorteo and points to its own upload', function () {
    Queue::fake();
    $poceada = sorteoPoceada();
    $file = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\nJuan,111,1\n");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $poceada->id])
        ->assertSessionHasErrors(['sorteo_id' => 'Este sorteo es de modalidad Estímulo Poceada: carga el archivo .txt desde la página del sorteo.']);

    Queue::assertNothingPushed();
    expect(ImportLog::count())->toBe(0)
        ->and(Inscripto::count())->toBe(0);
});

it('tells the user why participants cannot be cleaned while the import is unfinished', function () {
    $instancia = InstanciaSorteo::create(['sorteo_id' => $this->sorteo->id, 'nombre' => 'Instancia 1', 'fecha_ejecucion' => now()]);
    ImportLog::create(['sorteo_id' => $this->sorteo->id, 'file_name' => 'padron.csv', 'total_rows' => 10, 'status' => ImportStatus::Procesando]);

    $this->post(route('instancias.clean', $instancia))->assertSessionHasErrors('error');

    expect(session('errors')->first('error'))->toContain('todavía se está procesando');
});

it('numbers the chunks of an import', function () {
    Queue::fake();
    $filas = implode('', array_map(fn (int $n): string => "Juan,111,{$n}\n", range(1, 1001)));
    $file = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\n{$filas}");

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $this->sorteo->id])->assertSessionHasNoErrors();

    $numeros = Queue::pushed(ProcessCsvChunk::class)->map(fn (ProcessCsvChunk $job): int => $job->chunkNumber);
    expect($numeros->all())->toBe([1, 2]);
});

it('rejects a file larger than what the server accepts', function () {
    Queue::fake();
    $maximoKb = (int) min(51200, intdiv(UploadedFile::getMaxFilesize(), 1024));
    $file = UploadedFile::fake()->create('padron.csv', $maximoKb + 1, 'text/csv');

    $this->post(route('participantes.import'), ['file' => $file, 'sorteo_id' => $this->sorteo->id])
        ->assertSessionHasErrors('file');

    expect(session('errors')->get('file'))->toContain('El archivo no debe superar los '.intdiv($maximoKb, 1024).' MB.');
    Queue::assertNothingPushed();
});

it('tells the page the real upload limit', function () {
    $this->get(route('participantes', ['sorteo_id' => $this->sorteo->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('maxUploadKb', min(51200, intdiv(UploadedFile::getMaxFilesize(), 1024))));
});
