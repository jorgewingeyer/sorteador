<?php

use App\Actions\Instancia\UpdateInstancia;
use App\Actions\Instancia\VerificarTipoYFechaDeVenta;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Support/LineasPoceada.php';

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('creates a Poceada sorteo with daily and final instances', function () {
    Queue::fake();

    $this->post(route('sorteo.store'), [
        'nombre' => 'Estímulo',
        'modalidad' => 'poceada',
        'instancias' => [
            ['nombre' => 'Lunes', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'],
            ['nombre' => 'Final', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final', 'fecha_venta' => '2026-12-29'],
        ],
    ])->assertSessionHasNoErrors();

    $sorteo = Sorteo::where('nombre', 'Estímulo')->firstOrFail();
    $diaria = $sorteo->instancias()->where('nombre', 'Lunes')->first();
    $final = $sorteo->instancias()->where('nombre', 'Final')->first();

    expect($sorteo->modalidad)->toBe(ModalidadSorteo::Poceada)
        ->and($diaria->tipo)->toBe(TipoInstancia::Diaria)
        ->and($diaria->fecha_venta->toDateString())->toBe('2026-12-21')
        ->and($final->tipo)->toBe(TipoInstancia::Final)
        ->and($final->fecha_venta)->toBeNull();
});

it('rejects two finals and repeated sale dates', function () {
    $this->post(route('sorteo.store'), [
        'nombre' => 'Estímulo',
        'modalidad' => 'poceada',
        'instancias' => [
            ['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'],
            ['nombre' => 'B', 'fecha_ejecucion' => '2026-12-23T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'],
            ['nombre' => 'F1', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final'],
            ['nombre' => 'F2', 'fecha_ejecucion' => '2026-12-31T21:00', 'tipo' => 'final'],
        ],
    ])->assertSessionHasErrors([
        'instancias.0.fecha_venta' => 'Ya hay otra diaria con esa fecha de venta.',
        'instancias.1.fecha_venta' => 'Ya hay otra diaria con esa fecha de venta.',
        'instancias' => 'Solo puede haber una instancia final.',
    ]);

    expect(Sorteo::count())->toBe(0);
});

it('rejects a daily without sale date', function () {
    $this->post(route('sorteo.store'), [
        'nombre' => 'Estímulo',
        'modalidad' => 'poceada',
        'instancias' => [
            ['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria'],
            ['nombre' => 'B', 'fecha_ejecucion' => '2026-12-23T21:00'],
        ],
    ])->assertSessionHasErrors([
        'instancias.0.fecha_venta' => 'Indica la fecha de venta de la diaria.',
        'instancias.1.tipo' => 'Elige si la instancia es diaria o final.',
    ]);
});

it('refuses to change the modality once a file was loaded', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Poceada Test', 'modalidad' => 'padron'])
        ->assertSessionHasErrors(['modalidad' => 'La modalidad no se puede cambiar: el sorteo ya tiene archivos cargados.']);

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Poceada);
});

it('lets the modality change when the only file was discarded', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']], ImportStatus::Descartada);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Poceada Test', 'modalidad' => 'padron'])
        ->assertSessionHasNoErrors();

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Padron);
});

it('turns existing instances into dailies when switching to Poceada', function () {
    $sorteo = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 2]);
    $a = $sorteo->instancias()->create(['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22 21:00', 'estado' => InstanciaStatus::Pendiente]);
    $b = $sorteo->instancias()->create(['nombre' => 'B', 'fecha_ejecucion' => '2026-12-23 21:00', 'estado' => InstanciaStatus::Pendiente]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Padrón', 'modalidad' => 'poceada'])
        ->assertSessionHasNoErrors();

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Poceada)
        ->and($a->refresh()->tipo)->toBe(TipoInstancia::Diaria)
        ->and($a->fecha_venta->toDateString())->toBe('2026-12-22')
        ->and($b->refresh()->fecha_venta->toDateString())->toBe('2026-12-23');
});

it('prepares the lists after switching to Poceada', function () {
    Queue::fake();

    $sorteo = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 1]);
    $sorteo->instancias()->create(['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22 21:00', 'estado' => InstanciaStatus::Pendiente]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Padrón', 'modalidad' => 'poceada'])
        ->assertSessionHasNoErrors();

    Queue::assertPushed(
        PrepararListasDeSorteo::class,
        fn (PrepararListasDeSorteo $job): bool => $job->sorteoId === $sorteo->id && $job->instanciaId === null,
    );
});

it('does not prepare lists when the update keeps the modality or goes back to padron', function () {
    Queue::fake();

    $padron = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 1]);
    $poceada = sorteoPoceada();

    $this->patch(route('sorteo.update', $padron), ['nombre' => 'Padrón', 'modalidad' => 'padron'])->assertSessionHasNoErrors();
    $this->patch(route('sorteo.update', $poceada), ['nombre' => 'Poceada Test', 'modalidad' => 'padron'])->assertSessionHasNoErrors();

    Queue::assertNotPushed(PrepararListasDeSorteo::class);
});

it('refuses to switch to Poceada when two instances fall on the same day', function () {
    $sorteo = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 2]);
    $a = $sorteo->instancias()->create(['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22 10:00', 'estado' => InstanciaStatus::Pendiente]);
    $sorteo->instancias()->create(['nombre' => 'B', 'fecha_ejecucion' => '2026-12-22 21:00', 'estado' => InstanciaStatus::Pendiente]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Padrón', 'modalidad' => 'poceada'])
        ->assertSessionHasErrors(['modalidad' => 'Hay dos instancias el mismo día: indica la fecha de venta de cada una.']);

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($a->refresh()->tipo)->toBeNull()
        ->and($a->fecha_venta)->toBeNull();
});

it('clears type, sale date and list when going back to padron', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_armada_en' => now(), 'lista_error' => 'No se pudo preparar la lista.']);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Poceada Test', 'modalidad' => 'padron'])
        ->assertSessionHasNoErrors();

    $diaria->refresh();
    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($diaria->tipo)->toBeNull()
        ->and($diaria->fecha_venta)->toBeNull()
        ->and($diaria->lista_armada_en)->toBeNull()
        ->and($diaria->lista_error)->toBeNull();
});

it('keeps the modality when the update does not send it', function () {
    $sorteo = sorteoPoceada();

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Nuevo nombre'])->assertSessionHasNoErrors();

    expect($sorteo->refresh()->modalidad)->toBe(ModalidadSorteo::Poceada);
});

it('outdates the list when the sale date of a daily changes', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_armada_en' => now(), 'lista_error' => 'No se pudo preparar la lista.']);

    $this->patch(route('instancias.update', $diaria), [
        'nombre' => $diaria->nombre,
        'fecha_ejecucion' => '2026-12-22T21:00',
        'tipo' => 'diaria',
        'fecha_venta' => '2026-12-20',
    ])->assertSessionHasNoErrors();

    $diaria->refresh();
    expect($diaria->fecha_venta->toDateString())->toBe('2026-12-20')
        ->and($diaria->lista_armada_en)->toBeNull()
        ->and($diaria->lista_error)->toBeNull();
    Queue::assertPushed(PrepararListasDeSorteo::class, fn ($job) => $job->sorteoId === $sorteo->id && $job->instanciaId === $diaria->id);
});

it('keeps the list when type and sale date do not change', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_armada_en' => now()]);

    $this->patch(route('instancias.update', $diaria), [
        'nombre' => 'Otro nombre',
        'fecha_ejecucion' => '2026-12-22T21:00',
        'tipo' => 'diaria',
        'fecha_venta' => '2026-12-21',
    ])->assertSessionHasNoErrors();

    expect($diaria->refresh()->lista_armada_en)->not->toBeNull();
    Queue::assertNotPushed(PrepararListasDeSorteo::class);
});

it('refuses to change the type or the sale date of an instance with winners', function () {
    Queue::fake();
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']]);
    Ganador::forceCreate([
        'ticket_poceada_id' => $sorteo->tickets()->value('id'),
        'instancia_sorteo_id' => $diaria->id,
        'premio_instancia_id' => $diaria->premiosInstancia()->first()->id,
        'carton_number' => '1001',
        'winning_position' => 1,
    ]);

    $this->patch(route('instancias.update', $diaria), [
        'nombre' => $diaria->nombre,
        'fecha_ejecucion' => '2026-12-22T21:00',
        'tipo' => 'diaria',
        'fecha_venta' => '2026-12-20',
    ])->assertSessionHasErrors(['error' => 'La instancia ya tiene ganadores: no se puede cambiar el tipo ni la fecha de venta.']);

    expect($diaria->refresh()->fecha_venta->toDateString())->toBe('2026-12-21');
    Queue::assertNotPushed(PrepararListasDeSorteo::class);
});

it('keeps an optional extra sale date on the final and leaves it empty when not sent', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);
    $datos = ['nombre' => 'Final', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final'];

    $this->patch(route('instancias.update', $final), [...$datos, 'fecha_venta' => '2026-12-30'])->assertSessionHasNoErrors();

    expect($final->refresh()->fecha_venta->toDateString())->toBe('2026-12-30');

    $this->patch(route('instancias.update', $final), [...$datos, 'fecha_venta' => ''])->assertSessionHasNoErrors();

    expect($final->refresh()->fecha_venta)->toBeNull();
});

it('rejects an extra sale date of the final that already has a daily, and a daily on the final day', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);

    $this->patch(route('instancias.update', $final), ['nombre' => 'Final', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final', 'fecha_venta' => '2026-12-21'])
        ->assertSessionHasErrors(['fecha_venta' => VerificarTipoYFechaDeVenta::FECHA_REPETIDA]);

    $final->update(['fecha_venta' => '2026-12-30']);

    $this->post(route('sorteo.instancias.store', $sorteo), ['nombre' => 'D', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-30'])
        ->assertSessionHasErrors(['fecha_venta' => VerificarTipoYFechaDeVenta::FECHA_DE_LA_FINAL]);
});

it('validates the instances added to an existing Poceada sorteo', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');
    finalPoceada($sorteo);
    $base = ['nombre' => 'Nueva', 'fecha_ejecucion' => '2026-12-25T21:00'];

    $this->post(route('sorteo.instancias.store', $sorteo), [...$base, 'tipo' => 'diaria'])
        ->assertSessionHasErrors(['fecha_venta' => 'Indica la fecha de venta de la diaria.']);

    $this->post(route('sorteo.instancias.store', $sorteo), [...$base, 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'])
        ->assertSessionHasErrors(['fecha_venta' => 'Ya hay otra diaria con esa fecha de venta.']);

    $this->post(route('sorteo.instancias.store', $sorteo), [...$base, 'tipo' => 'final'])
        ->assertSessionHasErrors(['tipo' => 'Solo puede haber una instancia final.']);

    $this->post(route('sorteo.instancias.store', $sorteo), [...$base, 'tipo' => 'diaria', 'fecha_venta' => '2026-12-22'])
        ->assertSessionHasNoErrors();

    expect($sorteo->instancias()->count())->toBe(3)
        ->and($sorteo->instancias()->whereDate('fecha_venta', '2026-12-22')->exists())->toBeTrue();
});

it('lets an instance keep its own sale date and the only final when edited', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $final = finalPoceada($sorteo);

    $this->patch(route('instancias.update', $diaria), ['nombre' => 'X', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'])
        ->assertSessionHasNoErrors();
    $this->patch(route('instancias.update', $final), ['nombre' => 'F', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final'])
        ->assertSessionHasNoErrors();
});

it('keeps the padron creation as it was', function () {
    $this->post(route('sorteo.store'), [
        'nombre' => 'Padrón',
        'instancias' => [
            ['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'final', 'fecha_venta' => '2026-12-21'],
        ],
    ])->assertSessionHasNoErrors();

    $sorteo = Sorteo::where('nombre', 'Padrón')->firstOrFail();
    $instancia = $sorteo->instancias()->first();

    expect($sorteo->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($instancia->tipo)->toBeNull()
        ->and($instancia->fecha_venta)->toBeNull();

    $this->post(route('sorteo.instancias.store', $sorteo), ['nombre' => 'B', 'fecha_ejecucion' => '2026-12-23T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'])
        ->assertSessionHasNoErrors();
    expect(InstanciaSorteo::where('nombre', 'B')->first()->tipo)->toBeNull();
});

it('rejects malformed sale dates without hitting the database', function (mixed $fecha) {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');

    $this->post(route('sorteo.instancias.store', $sorteo), ['nombre' => 'N', 'fecha_ejecucion' => '2026-12-25T21:00', 'tipo' => 'diaria', 'fecha_venta' => $fecha])
        ->assertSessionHasErrors(['fecha_venta' => 'La fecha de venta no es válida.']);

    $this->post(route('sorteo.store'), [
        'nombre' => 'Estímulo',
        'modalidad' => 'poceada',
        'instancias' => [['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => $fecha]],
    ])->assertSessionHasErrors(['instancias.0.fecha_venta' => 'La fecha de venta no es válida.']);
})->with(['text' => 'abc', 'impossible' => '2026-13-45']);

it('validates the extra sale date of a new final and ignores it when creating the sorteo', function () {
    $sorteo = sorteoPoceada();
    diariaPoceada($sorteo, '2026-12-21');

    $this->post(route('sorteo.instancias.store', $sorteo), ['nombre' => 'F', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final', 'fecha_venta' => 'abc'])
        ->assertSessionHasErrors(['fecha_venta' => 'La fecha de venta no es válida.']);

    $this->post(route('sorteo.instancias.store', $sorteo), ['nombre' => 'F', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final', 'fecha_venta' => ''])
        ->assertSessionHasNoErrors();

    $this->post(route('sorteo.store'), [
        'nombre' => 'Otro',
        'modalidad' => 'poceada',
        'instancias' => [
            ['nombre' => 'A', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21'],
            ['nombre' => 'F', 'fecha_ejecucion' => '2026-12-30T21:00', 'tipo' => 'final', 'fecha_venta' => '2026-12-21'],
        ],
    ])->assertSessionHasNoErrors();

    expect(InstanciaSorteo::whereNotNull('fecha_venta')->where('tipo', TipoInstancia::Final)->exists())->toBeFalse();
});

it('re-checks the final and the sale date under lock when the actions are called directly', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $otra = diariaPoceada($sorteo, '2026-12-22');
    finalPoceada($sorteo);
    $base = ['sorteo_id' => $sorteo->id, 'nombre' => 'N', 'fecha_ejecucion' => '2026-12-25T21:00'];

    expect(fn () => StoreInstanciaSorteo::execute([...$base, 'tipo' => 'final']))
        ->toThrow(ValidationException::class, 'Solo puede haber una instancia final.')
        ->and(fn () => StoreInstanciaSorteo::execute([...$base, 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21']))
        ->toThrow(ValidationException::class, 'Ya hay otra diaria con esa fecha de venta.')
        ->and(fn () => UpdateInstancia::execute($otra, ['nombre' => 'X', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'diaria', 'fecha_venta' => '2026-12-21']))
        ->toThrow(ValidationException::class, 'Ya hay otra diaria con esa fecha de venta.')
        ->and(fn () => UpdateInstancia::execute($diaria, ['nombre' => 'X', 'fecha_ejecucion' => '2026-12-22T21:00', 'tipo' => 'final']))
        ->toThrow(ValidationException::class, 'Solo puede haber una instancia final.');

    expect($sorteo->instancias()->count())->toBe(3)
        ->and($otra->refresh()->fecha_venta->toDateString())->toBe('2026-12-22')
        ->and($diaria->refresh()->tipo)->toBe(TipoInstancia::Diaria);
});

it('records the modality change in the log', function () {
    Log::spy();
    $sorteo = Sorteo::create(['nombre' => 'Padrón', 'instancias_por_sorteo' => 1]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Padrón', 'modalidad' => 'poceada'])->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $datos = []): bool => ($datos['modalidad'] ?? null) === ['padron', 'poceada'])->once();
});
