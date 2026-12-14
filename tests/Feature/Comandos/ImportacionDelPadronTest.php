<?php

use App\Actions\Participantes\ImportParticipantesFromCSV;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Models\ImportLog;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Queue::fake();
    $this->sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
});

it('stores the SHA-256 of the uploaded csv and lists it in the import history', function () {
    $contenido = "Nombre,DNI,Nro. Carton\nJuan,111,1\nMaria,222,2\n";

    ImportParticipantesFromCSV::execute(UploadedFile::fake()->createWithContent('padron.csv', $contenido), $this->sorteo->id);

    expect(ImportLog::sole()->sha256)->toBe(hash('sha256', $contenido));

    $this->actingAs(User::factory()->create())
        ->getJson(route('participantes.logs', ['sorteo_id' => $this->sorteo->id]))
        ->assertOk()
        ->assertJsonPath('data.0.sha256', hash('sha256', $contenido));
});

it('stores the SHA-256 even when the csv has no rows', function () {
    ImportParticipantesFromCSV::execute(UploadedFile::fake()->createWithContent('vacio.csv', "Nombre,DNI,Nro. Carton\n"), $this->sorteo->id);

    expect(ImportLog::sole()->sha256)->toBe(hash('sha256', "Nombre,DNI,Nro. Carton\n"));
});

it('refuses to import while a draw is in progress', function () {
    Cache::add("sorteo:turno:{$this->sorteo->id}", 'x', 10);
    $archivo = UploadedFile::fake()->createWithContent('padron.csv', "Nombre,DNI,Nro. Carton\nJuan,111,1\n");

    expect(fn () => ImportParticipantesFromCSV::execute($archivo, $this->sorteo->id))
        ->toThrow(ValidationException::class, ExigirSinSorteoEnCurso::SORTEO_EN_CURSO);

    expect(ImportLog::count())->toBe(0);
    Queue::assertNothingPushed();

    $this->actingAs(User::factory()->create())
        ->post(route('participantes.import'), ['file' => $archivo, 'sorteo_id' => $this->sorteo->id])
        ->assertSessionHasErrors(['error' => ExigirSinSorteoEnCurso::SORTEO_EN_CURSO]);

    expect(ImportLog::count())->toBe(0);
});
