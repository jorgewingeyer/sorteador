<?php

namespace Tests\Unit\Actions\Participantes;

use App\Actions\Participantes\ImportParticipantesFromCSV;
use App\Enums\ImportStatus;
use App\Jobs\ProcessCsvChunk;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\Sorteo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportParticipantesFromCSVTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_participantes_from_csv(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        Storage::fake('local');
        $content = "Nombre,DNI,Nro. Carton,Tel.\nJuan Perez,12345678,1001,111111\nMaria Gomez,87654321,1002,222222\n";
        $file = UploadedFile::fake()->createWithContent('participantes.csv', $content);

        ImportParticipantesFromCSV::execute($file, $sorteo->id);

        $this->assertEquals(2, Inscripto::count());
        $this->assertDatabaseHas('inscriptos', ['dni' => '12345678', 'carton_number' => '1001']);
        $this->assertDatabaseHas('inscriptos', ['dni' => '87654321', 'carton_number' => '1002']);
    }

    public function test_it_handles_incremental_import_ignoring_duplicates(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        $oldLog = ImportLog::create([
            'sorteo_id' => $sorteo->id,
            'file_name' => 'first.csv',
            'file_size' => 100,
            'total_rows' => 1,
            'imported_rows' => 1,
            'skipped_rows' => 0,
            'error_log' => [],
        ]);

        Inscripto::create([
            'sorteo_id' => $sorteo->id,
            'full_name' => 'Juan Perez',
            'dni' => '12345678',
            'carton_number' => '1001',
            'import_log_id' => $oldLog->id,
        ]);

        $content = "Nombre,DNI,Nro. Carton\nJuan Perez,12345678,1001\nNuevo Usuario,55555555,2001\n";
        $file = UploadedFile::fake()->createWithContent('update.csv', $content);

        ImportParticipantesFromCSV::execute($file, $sorteo->id);

        // 2 registros en total (1 existente + 1 nuevo)
        $this->assertEquals(2, Inscripto::count());
        $this->assertDatabaseHas('inscriptos', ['dni' => '55555555']);
    }

    public function test_it_updates_import_log_id_on_existing_records(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        $oldLog = ImportLog::create([
            'sorteo_id' => $sorteo->id,
            'file_name' => 'first.csv',
            'file_size' => 100,
            'total_rows' => 1,
            'imported_rows' => 1,
            'skipped_rows' => 0,
            'error_log' => [],
        ]);

        // Participante existente del import viejo
        Inscripto::create([
            'sorteo_id' => $sorteo->id,
            'full_name' => 'Juan Perez',
            'dni' => '12345678',
            'carton_number' => '1001',
            'import_log_id' => $oldLog->id,
        ]);

        // CSV nuevo (acumulativo) que incluye al participante existente + uno nuevo
        $content = "Nombre,DNI,Nro. Carton\nJuan Perez,12345678,1001\nNuevo Usuario,55555555,2001\n";
        $file = UploadedFile::fake()->createWithContent('update.csv', $content);

        ImportParticipantesFromCSV::execute($file, $sorteo->id);

        // El import_log_id del participante existente debe haber sido actualizado al nuevo log
        $newLog = ImportLog::where('sorteo_id', $sorteo->id)->latest('id')->first();
        $this->assertNotEquals($oldLog->id, $newLog->id);

        $inscripto = Inscripto::where('dni', '12345678')->first();
        $this->assertEquals($newLog->id, $inscripto->import_log_id);

        // El nuevo participante también debe tener el nuevo import_log_id
        $nuevo = Inscripto::where('dni', '55555555')->first();
        $this->assertEquals($newLog->id, $nuevo->import_log_id);
    }

    public function test_it_marks_the_import_as_completed_when_every_row_was_processed(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        ImportParticipantesFromCSV::execute($this->csvWithRows(2500), $sorteo->id);

        $log = ImportLog::sole();
        $this->assertSame(ImportStatus::Completada, $log->status);
        $this->assertSame(2500, $log->total_rows);
        $this->assertSame(2500, $log->imported_rows);
        $this->assertSame(2500, Inscripto::count());
    }

    public function test_it_queues_one_job_per_thousand_rows_without_processing_them(): void
    {
        Queue::fake();
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        ImportParticipantesFromCSV::execute($this->csvWithRows(2500), $sorteo->id);

        Queue::assertPushed(ProcessCsvChunk::class, 3);
        $log = ImportLog::sole();
        $this->assertSame(ImportStatus::Procesando, $log->status);
        $this->assertSame(2500, $log->total_rows);
        $this->assertSame(0, Inscripto::count());
    }

    public function test_a_new_import_replaces_an_unfinished_import_of_the_same_sorteo(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
        $otroSorteo = Sorteo::create(['nombre' => 'Otro Sorteo', 'instancias_por_sorteo' => 10]);
        $abandoned = ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'a.csv', 'total_rows' => 10, 'status' => ImportStatus::Procesando]);
        $completed = ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'b.csv', 'total_rows' => 10, 'status' => ImportStatus::Completada]);
        $otherSorteoImport = ImportLog::create(['sorteo_id' => $otroSorteo->id, 'file_name' => 'c.csv', 'total_rows' => 10, 'status' => ImportStatus::Procesando]);

        ImportParticipantesFromCSV::execute($this->csvWithRows(1), $sorteo->id);

        $this->assertSame(ImportStatus::Fallida, $abandoned->refresh()->status);
        $this->assertSame(ImportStatus::Completada, $completed->refresh()->status);
        $this->assertSame(ImportStatus::Procesando, $otherSorteoImport->refresh()->status);
    }

    public function test_it_marks_the_import_as_failed_when_the_csv_has_no_rows(): void
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        $result = ImportParticipantesFromCSV::execute($this->csvWithRows(0), $sorteo->id);

        $log = ImportLog::sole();
        $this->assertSame('error', $result['status']);
        $this->assertSame(ImportStatus::Fallida, $log->status);
        $this->assertStringContainsString('no contiene registros', $log->error_log[0]['error']);
    }

    public function test_it_reads_the_csv_without_triggering_a_deprecation_per_row(): void
    {
        $this->withoutDeprecationHandling();
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);

        $result = ImportParticipantesFromCSV::execute($this->csvWithRows(2), $sorteo->id);

        $this->assertSame([], $result['errors']);
    }

    private function csvWithRows(int $rows): UploadedFile
    {
        $content = "Nombre,DNI,Nro. Carton\n";

        for ($carton = 1; $carton <= $rows; $carton++) {
            $content .= "Prueba Test,99999999,{$carton}\n";
        }

        return UploadedFile::fake()->createWithContent('padron.csv', $content);
    }
}
