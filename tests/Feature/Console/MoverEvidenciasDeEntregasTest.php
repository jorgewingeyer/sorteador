<?php

use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

/**
 * Una entrega por cada ruta, cada una con su ganador.
 *
 * @param  array<int, string|null>  $rutas
 * @return array<int, EntregaPremio>
 */
function entregasConFoto(array $rutas): array
{
    $sorteo = Sorteo::create(['nombre' => 'Sorteo de entregas', 'instancias_por_sorteo' => 1]);
    $instancia = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'Instancia 1', 'fecha_ejecucion' => now()]);
    $premioInstancia = PremioInstancia::create([
        'instancia_sorteo_id' => $instancia->id,
        'premio_id' => Premio::create(['nombre' => 'Premio'])->id,
        'posicion' => 1,
    ]);

    // Cada ganador con su titular: en PostgreSQL un ganador necesita inscripto o ticket (ganadores_titular_check)
    return collect($rutas)->values()->map(fn (?string $ruta, int $indice): EntregaPremio => EntregaPremio::create([
        'ganador_id' => Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => (string) (1000 + $indice),
            'premio_instancia_id' => $premioInstancia->id,
            'winning_position' => 1,
            'inscripto_id' => Inscripto::create([
                'sorteo_id' => $sorteo->id,
                'dni' => (string) (30000000 + $indice),
                'full_name' => "Titular {$indice}",
                'carton_number' => (string) (1000 + $indice),
            ])->id,
        ])->id,
        'foto_evidencia_path' => $ruta,
    ]))->all();
}

it('moves the photos from the public disk to the private one with the same path', function () {
    Storage::disk('public')->put('evidencia_entregas/a.jpg', 'foto a');
    Storage::disk('public')->put('evidencia_entregas/b.jpg', 'foto b');
    [$a, $b] = entregasConFoto(['evidencia_entregas/a.jpg', 'evidencia_entregas/b.jpg']);

    $this->artisan('entregas:mover-evidencias')
        ->expectsOutputToContain('Movidas: 2')
        ->expectsOutputToContain('Ya estaban en el disco privado: 0')
        ->expectsOutputToContain('Faltan (no están en ningún disco): 0')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing(['evidencia_entregas/a.jpg', 'evidencia_entregas/b.jpg']);
    expect(Storage::disk('local')->get('evidencia_entregas/a.jpg'))->toBe('foto a')
        ->and(Storage::disk('local')->get('evidencia_entregas/b.jpg'))->toBe('foto b')
        ->and($a->refresh()->foto_evidencia_path)->toBe('evidencia_entregas/a.jpg')
        ->and($b->refresh()->foto_evidencia_path)->toBe('evidencia_entregas/b.jpg');
});

it('changes nothing in a dry run', function () {
    Storage::disk('public')->put('evidencia_entregas/a.jpg', 'foto a');
    entregasConFoto(['evidencia_entregas/a.jpg']);

    $this->artisan('entregas:mover-evidencias', ['--dry-run' => true])
        ->expectsOutputToContain('Ensayo: no se copia ni se borra ningún archivo.')
        ->expectsOutputToContain('Se moverían: 1')
        ->assertSuccessful();

    Storage::disk('public')->assertExists('evidencia_entregas/a.jpg');
    Storage::disk('local')->assertMissing('evidencia_entregas/a.jpg');
});

it('counts the photos already private and the missing ones', function () {
    Storage::disk('local')->put('evidencia_entregas/privada.jpg', 'privada');
    entregasConFoto(['evidencia_entregas/privada.jpg', 'evidencia_entregas/perdida.jpg', null]);

    $this->artisan('entregas:mover-evidencias')
        ->expectsOutputToContain('Movidas: 0')
        ->expectsOutputToContain('Ya estaban en el disco privado: 1')
        ->expectsOutputToContain('Faltan (no están en ningún disco): 1')
        ->assertSuccessful();

    expect(Storage::disk('local')->get('evidencia_entregas/privada.jpg'))->toBe('privada');
});

it('deletes the public copy of a photo already copied with the same content', function () {
    Storage::disk('public')->put('evidencia_entregas/a.jpg', 'foto a');
    Storage::disk('local')->put('evidencia_entregas/a.jpg', 'foto a');
    entregasConFoto(['evidencia_entregas/a.jpg']);

    $this->artisan('entregas:mover-evidencias')
        ->expectsOutputToContain('Movidas: 1')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('evidencia_entregas/a.jpg');
    expect(Storage::disk('local')->get('evidencia_entregas/a.jpg'))->toBe('foto a');
});

it('leaves both copies when their content differs', function () {
    Storage::disk('public')->put('evidencia_entregas/a.jpg', 'original');
    Storage::disk('local')->put('evidencia_entregas/a.jpg', 'distinta');
    entregasConFoto(['evidencia_entregas/a.jpg']);

    $this->artisan('entregas:mover-evidencias')
        ->expectsOutputToContain('contenido distinto')
        ->expectsOutputToContain('Con error (no se borró la copia pública): 1')
        ->assertFailed();

    expect(Storage::disk('public')->get('evidencia_entregas/a.jpg'))->toBe('original')
        ->and(Storage::disk('local')->get('evidencia_entregas/a.jpg'))->toBe('distinta');
});

it('reports public files without a delivery and leaves them', function () {
    Storage::disk('public')->put('evidencia_entregas/huerfana.jpg', 'sin entrega');

    $this->artisan('entregas:mover-evidencias')
        ->expectsOutputToContain('Archivos en el disco público sin entrega asociada (no se tocan): 1')
        ->assertSuccessful();

    Storage::disk('public')->assertExists('evidencia_entregas/huerfana.jpg');
});

it('serves a moved photo to a signed in user', function () {
    Storage::disk('public')->put('evidencia_entregas/a.jpg', 'foto a');
    [$entrega] = entregasConFoto(['evidencia_entregas/a.jpg']);

    $this->artisan('entregas:mover-evidencias')->assertSuccessful();

    $respuesta = $this->actingAs(User::factory()->create())->get(route('entregas.evidencia', $entrega));

    $respuesta->assertOk();
    expect($respuesta->streamedContent())->toBe('foto a');
});
