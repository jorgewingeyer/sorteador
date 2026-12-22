<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Enums\DisenoPantalla;
use App\Enums\ImportStatus;
use App\Models\Agencia;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('shows the form for a new sorteo', function () {
    $this->get(route('sorteo.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('sorteo/nuevo'));
});

it('creates a sorteo with its instances and opens its page', function () {
    $respuesta = $this->post(route('sorteo.store'), [
        'nombre' => 'DeporBingo',
        'descripcion' => '',
        'instancias' => [
            ['nombre' => 'Primero', 'fecha_ejecucion' => '2026-12-24T21:00'],
            ['nombre' => 'Segundo', 'fecha_ejecucion' => '2026-12-25T21:00'],
        ],
    ]);

    $sorteo = Sorteo::sole();

    $respuesta->assertSessionHasNoErrors()->assertRedirect(route('sorteo.show', $sorteo));

    expect($sorteo->instancias()->orderBy('id')->pluck('nombre')->all())->toBe(['Primero', 'Segundo'])
        ->and($sorteo->instancias()->orderBy('id')->first()->fecha_ejecucion->format('d/m/Y H:i'))->toBe('24/12/2026 21:00')
        ->and($sorteo->instancias_por_sorteo)->toBe(2);
});

it('creates a sorteo without instances', function () {
    $this->post(route('sorteo.store'), ['nombre' => 'Sin fechas'])->assertSessionHasNoErrors();

    expect(Sorteo::sole()->instancias()->count())->toBe(0);
});

it('does not create anything when an instance is not valid', function (array $instancia, string $campo, string $mensaje) {
    $this->post(route('sorteo.store'), [
        'nombre' => 'DeporBingo',
        'instancias' => [['nombre' => 'Primero', 'fecha_ejecucion' => '2026-12-24T21:00'], $instancia],
    ])->assertSessionHasErrors([$campo => $mensaje]);

    expect(Sorteo::count())->toBe(0)
        ->and(InstanciaSorteo::count())->toBe(0);
})->with([
    'sin nombre' => [['nombre' => '', 'fecha_ejecucion' => '2026-12-24T21:00'], 'instancias.1.nombre', 'El nombre es requerido.'],
    'sin fecha' => [['nombre' => 'X', 'fecha_ejecucion' => ''], 'instancias.1.fecha_ejecucion', 'Elige la fecha y la hora de ejecución.'],
    'fecha inválida' => [['nombre' => 'X', 'fecha_ejecucion' => '2026-13-40T21:00'], 'instancias.1.fecha_ejecucion', 'La fecha y la hora no son válidas.'],
]);

it('does not limit how many instances a sorteo has', function () {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);

    foreach (['Uno', 'Dos', 'Tres'] as $nombre) {
        StoreInstanciaSorteo::execute(['sorteo_id' => $sorteo->id, 'nombre' => $nombre, 'fecha_ejecucion' => '2026-12-24T21:00']);
    }

    expect($sorteo->instancias()->count())->toBe(3)
        ->and($sorteo->refresh()->instancias_por_sorteo)->toBe(3);
});

it('shows the page of a sorteo with what is missing', function () {
    $caso = crearSorteo(cantidades: [1, 3]);
    CleanParticipantesAction::execute($caso->instancia->id);
    InstanciaSorteo::create(['sorteo_id' => $caso->sorteo->id, 'nombre' => 'Dos', 'fecha_ejecucion' => now()->addDay(), 'estado' => 'pendiente']);

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sorteo/detalle')
            ->where('sorteo.nombre', 'Sorteo Test')
            ->where('padron.file_name', 'padron.csv')
            ->where('padron.status', 'completada')
            ->where('padron.total_rows', 3)
            ->has('instancias', 2)
            ->where('instancias.0.paso', 'lista')
            ->where('instancias.0.participantes', 3)
            ->where('instancias.0.premios.1.nombre', 'Premio 2')
            ->where('instancias.0.premios.1.cantidad', 3)
            ->where('instancias.1.paso', 'sin_premios')
            ->has('maxUploadKb'));
});

it('counts the drawn cartones and the deliveries that are pending', function () {
    $caso = crearSorteo(cantidades: [1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancias.0.paso', 'finalizada')
            ->where('instancias.0.ganadores', 1)
            ->where('instancias.0.entregas_pendientes', 1));
});

it('counts a shared carton as one prize to deliver', function () {
    $caso = crearSorteo(cantidades: [1], cartones: ['1001']);
    crearImport($caso->sorteo, ['1001'], 'a');
    Inscripto::where('dni', 'dni-1001')->update(['import_log_id' => ImportLog::max('id')]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancias.0.ganadores', 1)
            ->where('instancias.0.entregas_pendientes', 1));
});

it('says when a list is not up to date, also while something else is missing', function () {
    $caso = crearSorteo(cantidades: [1]);
    CleanParticipantesAction::execute($caso->instancia->id);
    $sinLista = InstanciaSorteo::create(['sorteo_id' => $caso->sorteo->id, 'nombre' => 'Dos', 'fecha_ejecucion' => now()->addDay(), 'estado' => 'pendiente']);

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancias.0.lista_al_dia', true)
            ->where('instancias.1.paso', 'sin_premios')
            ->where('instancias.1.lista_al_dia', false));

    CleanParticipantesAction::execute($sinLista->id);

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('instancias.1.lista_al_dia', true));
});

it('does not wait for the list of a finished or started instance', function () {
    $caso = crearSorteo(cantidades: [2]);
    CleanParticipantesAction::execute($caso->instancia->id);
    sortear($caso->instancia);
    crearImport($caso->sorteo, ['9999'], 'nuevo');

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancias.0.paso', 'lista_vieja')
            ->where('instancias.0.lista_al_dia', true));
});

it('shows the progress of an import', function () {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    ImportLog::create(['sorteo_id' => $sorteo->id, 'file_name' => 'x.csv', 'total_rows' => 10, 'imported_rows' => 4, 'skipped_rows' => 1, 'status' => ImportStatus::Procesando]);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('padron.status', 'procesando')
            ->where('padron.processed_rows', 5)
            ->has('instancias', 0));
});

it('shows the page of a sorteo without a padron', function () {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('padron', null));
});

it('says which sorteo would be deactivated, because only one can be active', function () {
    $activo = Sorteo::create(['nombre' => 'El activo', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    $inactivo = Sorteo::create(['nombre' => 'El inactivo', 'instancias_por_sorteo' => 1, 'is_active' => false]);

    $this->get(route('sorteo.show', $inactivo))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('otroActivo', 'El activo'));

    $this->get(route('sorteo.show', $activo))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('otroActivo', null));

    $this->postJson(route('sorteo.toggleStatus', $inactivo), ['is_active' => true])->assertOk();

    expect(Sorteo::where('is_active', true)->pluck('nombre')->all())->toBe(['El inactivo']);
});

it('corrects the name and the description of a sorteo', function () {
    Log::spy();
    $sorteo = Sorteo::create(['nombre' => 'Mal', 'instancias_por_sorteo' => 1]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Bien', 'descripcion' => 'Con premios'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($sorteo->refresh()->nombre)->toBe('Bien')
        ->and($sorteo->descripcion)->toBe('Con premios');

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto = []) => $mensaje === "Sorteo {$sorteo->id} modificado"
        && $contexto['user_id'] === $this->user->id
        && $contexto['antes']['nombre'] === 'Mal'
        && $contexto['despues']['nombre'] === 'Bien');
});

it('requires a name to correct a sorteo', function () {
    $sorteo = Sorteo::create(['nombre' => 'Original', 'instancias_por_sorteo' => 1]);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => ''])->assertSessionHasErrors('nombre');

    expect($sorteo->refresh()->nombre)->toBe('Original');
});

it('goes back to the page where the csv was uploaded', function () {
    Queue::fake();
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    $archivo = UploadedFile::fake()->createWithContent('padron.csv', "dni,nombre,apellido,nro_carton\n1,A,B,100\n");

    $this->from(route('sorteo.show', $sorteo))
        ->post(route('participantes.import'), ['file' => $archivo, 'sorteo_id' => $sorteo->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sorteo.show', $sorteo));
});

it('lists every sorteo with its summary', function () {
    $caso = crearSorteo();
    CleanParticipantesAction::execute($caso->instancia->id);

    $this->getJson(route('sorteo.list'))
        ->assertOk()
        ->assertJsonPath('data.0.resumen.paso', 'lista')
        ->assertJsonPath('data.0.resumen.cantidad', 1);
});

it('does not run one query per instance to list the sorteos', function () {
    $contar = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson(route('sorteo.list'))->assertOk();

        return count(DB::getQueryLog());
    };

    crearSorteo();
    $conUno = $contar();
    crearSorteo();
    crearSorteo();

    expect($contar())->toBe($conUno);
});

it('requires a session', function (string $metodo, string $ruta) {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    auth()->logout();

    $this->{$metodo}(route($ruta, $ruta === 'sorteo.create' ? [] : $sorteo))->assertRedirect(route('login'));
})->with([
    ['get', 'sorteo.create'],
    ['get', 'sorteo.show'],
    ['patch', 'sorteo.update'],
    ['get', 'sorteo.premios.edit'],
    ['put', 'sorteo.premios.update'],
]);

it('creates a sorteo with its own screen design', function () {
    $this->post(route('sorteo.store'), ['nombre' => 'Navidad', 'diseno' => 'navidad-esferas'])->assertSessionHasNoErrors();

    expect(Sorteo::sole()->diseno)->toBe(DisenoPantalla::NavidadEsferas);
});

it('creates a sorteo that uses the general design', function () {
    $this->post(route('sorteo.store'), ['nombre' => 'Común'])->assertSessionHasNoErrors();

    expect(Sorteo::sole()->diseno)->toBeNull();
});

it('changes the design of a sorteo, keeps it when not sent and logs it', function () {
    Log::spy();
    $sorteo = crearSorteo()->sorteo;

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Sorteo Test', 'diseno' => 'navidad-luces'])->assertSessionHasNoErrors();
    expect($sorteo->fresh()->diseno)->toBe(DisenoPantalla::NavidadLuces);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Otro nombre'])->assertSessionHasNoErrors();
    expect($sorteo->fresh()->diseno)->toBe(DisenoPantalla::NavidadLuces);

    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Otro nombre', 'diseno' => null])->assertSessionHasNoErrors();
    expect($sorteo->fresh()->diseno)->toBeNull();

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto = []) => $mensaje === "Sorteo {$sorteo->id} modificado"
        && $contexto['antes']['diseno'] === null
        && $contexto['despues']['diseno'] === 'navidad-luces');
});

it('rejects an unknown design for a sorteo', function () {
    $this->post(route('sorteo.store'), ['nombre' => 'Navidad', 'diseno' => 'carnaval'])
        ->assertSessionHasErrors(['diseno' => 'Elige un diseño de la lista.']);
    $this->patch(route('sorteo.update', crearSorteo()->sorteo), ['nombre' => 'Sorteo Test', 'diseno' => 'carnaval'])
        ->assertSessionHasErrors(['diseno' => 'Elige un diseño de la lista.']);
});

it('sends the design with the sorteo', function () {
    $sorteo = crearSorteo()->sorteo;
    $sorteo->update(['diseno' => DisenoPantalla::NavidadRegalo]);

    $this->get(route('sorteo.show', $sorteo))->assertInertia(fn (AssertableInertia $page) => $page->where('sorteo.diseno', 'navidad-regalo'));
});

it('creates and edits a sorteo with any design', function (DisenoPantalla $diseno) {
    $this->post(route('sorteo.store'), ['nombre' => 'Con diseño', 'diseno' => $diseno->value])->assertSessionHasNoErrors();
    expect(Sorteo::sole()->diseno)->toBe($diseno);

    $sorteo = crearSorteo()->sorteo;
    $this->patch(route('sorteo.update', $sorteo), ['nombre' => 'Sorteo Test', 'diseno' => $diseno->value])->assertSessionHasNoErrors();
    expect($sorteo->fresh()->diseno)->toBe($diseno);
})->with(fn () => DisenoPantalla::cases());

it('sends the imports of a Poceada sorteo to its page', function () {
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000001']], ImportStatus::PorConfirmar);
    diariaPoceada($sorteo, '2026-12-21');
    finalPoceada($sorteo);
    Agencia::factory()->create(['sincronizada_en' => '2026-12-22 08:30:00']);

    $this->get(route('sorteo.show', $sorteo))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sorteo.modalidad', 'poceada')
            ->where('padron', null)
            ->has('archivos', 1)
            ->where('archivos.0.status', 'por_confirmar')
            ->where('archivos.0.sin_localidad.tickets', 1)
            ->where('agencias.cantidad', 1)
            ->where('agencias.actualizadas_en', Carbon::parse('2026-12-22 08:30:00')->toISOString())
            ->where('instancias.0.tipo', 'diaria')
            ->where('instancias.0.fecha_venta', '2026-12-21')
            ->where('instancias.0.fecha_venta_texto', '21/12/2026')
            ->where('instancias.0.lista_al_dia', false)
            ->where('instancias.1.tipo', 'final')
            ->where('instancias.1.fecha_venta', null)
            ->where('instancias.1.fecha_venta_texto', null)
            ->has('maxUploadKbPoceada'));
});

it('sends why the list of a Poceada instance could not be prepared', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_error' => 'No se pudo preparar la lista.']);
    finalPoceada($sorteo);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('instancias.0.lista_error', 'No se pudo preparar la lista.')
            ->where('instancias.0.lista_al_dia', false)
            ->where('instancias.1.lista_error', null));
});

it('marks a Poceada list as up to date once it was built', function () {
    $sorteo = sorteoPoceada();
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $diaria->update(['lista_armada_en' => now()]);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('instancias.0.lista_al_dia', true));
});

it('sends no Poceada imports and a null tipo for a padron sorteo', function () {
    $caso = crearSorteo();
    crearImport($caso->sorteo, ['1001'], 'a');

    $this->get(route('sorteo.show', $caso->sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sorteo.modalidad', 'padron')
            ->where('archivos', null)
            ->where('instancias.0.tipo', null)
            ->where('instancias.0.fecha_venta', null)
            ->whereNot('padron', null));
});

it('warns on the sorteo page when the queue is not processing', function () {
    config(['queue.default' => 'database']);
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);
    $haceDiezMinutos = now()->subMinutes(10)->getTimestamp();
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => $haceDiezMinutos, 'created_at' => $haceDiezMinutos,
    ]);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cola.pendientes', 1)
            ->where('cola.demorada', true)
            ->where('cola.fallidos_ultimas_24h', 0));
});

it('reports a queue at day on the sorteo page', function () {
    $sorteo = Sorteo::create(['nombre' => 'S', 'instancias_por_sorteo' => 1]);

    $this->get(route('sorteo.show', $sorteo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cola.demorada', false)
            ->where('cola.mas_antiguo_desde', null));
});
