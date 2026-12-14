<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Sorteo\RegisterEntregaPremioAction;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    $this->ganador = Ganador::sole();
});

it('refuses the delivery of a winner that was reset before', function () {
    $id = $this->ganador->id;
    $this->ganador->delete();

    expect(fn () => RegisterEntregaPremioAction::execute($id, []))->toThrow(Exception::class, RegisterEntregaPremioAction::GANADOR_RESETEADO)
        ->and(EntregaPremio::count())->toBe(0);
});

it('refuses the delivery and removes its photo when the winner is reset while it is being registered', function () {
    // El reseteo llega entre la primera lectura del ganador y el bloqueo de su instancia
    InstanciaSorteo::retrieved(function (): void {
        Ganador::query()->delete();
    });

    expect(fn () => RegisterEntregaPremioAction::execute($this->ganador->id, [], UploadedFile::fake()->image('entrega.jpg')))
        ->toThrow(Exception::class, RegisterEntregaPremioAction::GANADOR_RESETEADO)
        ->and(EntregaPremio::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
