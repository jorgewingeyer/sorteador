<?php

use App\Actions\Agencias\SincronizarAgencias;
use App\Exceptions\AgenciasNoDisponibles;
use App\Models\Agencia;
use App\Models\TicketPoceada;
use App\Models\TicketPoceadaDescartado;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

const URL_DEL_SERVICIO = 'https://servicio.test';

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('services.agencias', [
        'url' => URL_DEL_SERVICIO.'/',
        'client_id' => 'cliente-1',
        'username' => 'usuario-ws',
        'password' => 'clave-secreta',
    ]);
});

/**
 * Una agencia como la entrega el servicio, con los datos personales que no se guardan.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function agenciaDelServicio(int $agencia, int $subagencia, string $localidad, array $cambios = []): array
{
    return [
        'Agencia' => $agencia,
        'Subagencia' => $subagencia,
        'Zona' => 1,
        'Localidad' => $localidad,
        'Estado' => 'Activo',
        'Titular' => 'PÉREZ, JUAN',
        'Documento' => '20123456',
        'Cuit' => '20201234563',
        'Telefono' => '3624-000000',
        'email' => 'agencia@example.com',
        'Direccion' => 'CALLE 123',
        'Colaboradores' => [['ApeNomColaborador' => 'GÓMEZ, ANA', 'NroDoc_col' => '30123456']],
        ...$cambios,
    ];
}

/**
 * Simula el servicio: el token y la lista dada.
 *
 * @param  array<int, mixed>|string  $lista
 */
function servicioDeAgencias(array|string $lista, int $estadoDeLaLista = 200): void
{
    Http::fake([
        URL_DEL_SERVICIO.SincronizarAgencias::RUTA_TOKEN => Http::response(['access_token' => 'token-1', 'scope' => 'FullControl']),
        URL_DEL_SERVICIO.SincronizarAgencias::RUTA_AGENCIAS => Http::response($lista, $estadoDeLaLista),
    ]);
}

function ticketDelPuntoDeVenta(int $agencia, int $subagencia, ?string $localidad = null): TicketPoceada
{
    $carga = cargaPoceada(sorteoPoceada(), ['2026-12-21' => [str_pad((string) random_int(1, 999999), 18, '0', STR_PAD_LEFT)]]);
    $ticket = $carga->tickets()->sole();
    $ticket->update(['agencia' => $agencia, 'subagencia' => $subagencia, 'localidad' => $localidad]);

    return $ticket;
}

it('stores the locality of each point of sale and none of the personal data', function () {
    servicioDeAgencias([
        agenciaDelServicio(1, 0, 'RESISTENCIA'),
        agenciaDelServicio(635, 3, '  presidencia   roque saenz peña ', ['Zona' => 4, 'Estado' => 'Baja']),
    ]);

    $resultado = SincronizarAgencias::execute();

    expect($resultado)->toBe(['agencias' => 2, 'omitidas' => 0, 'tickets_completados' => 0])
        ->and(Schema::getColumnListing('agencias'))->toEqualCanonicalizing(['id', 'agencia', 'subagencia', 'zona', 'localidad', 'estado', 'sincronizada_en'])
        ->and(Agencia::query()->orderBy('agencia')->get(['agencia', 'subagencia', 'zona', 'localidad', 'estado'])->toArray())->toBe([
            ['agencia' => 1, 'subagencia' => 0, 'zona' => 1, 'localidad' => 'RESISTENCIA', 'estado' => 'Activo'],
            ['agencia' => 635, 'subagencia' => 3, 'zona' => 4, 'localidad' => 'PRESIDENCIA ROQUE SAENZ PEÑA', 'estado' => 'Baja'],
        ]);
});

it('asks for a token with the credentials and sends it with the request for the list', function () {
    servicioDeAgencias([agenciaDelServicio(1, 0, 'RESISTENCIA')]);

    SincronizarAgencias::execute();

    Http::assertSentInOrder([
        fn (Request $pedido): bool => $pedido->method() === 'POST'
            && $pedido->url() === URL_DEL_SERVICIO.SincronizarAgencias::RUTA_TOKEN
            && $pedido->isForm()
            && $pedido->data() === [
                'client_id' => 'cliente-1',
                'grant_type' => 'password',
                'scope' => 'FullControl',
                'username' => 'usuario-ws',
                'password' => 'clave-secreta',
            ],
        fn (Request $pedido): bool => $pedido->method() === 'GET'
            && $pedido->url() === URL_DEL_SERVICIO.SincronizarAgencias::RUTA_AGENCIAS
            && $pedido->header('Authorization') === ['OAuth token-1'],
    ]);
});

it('updates the catalog and keeps the points of sale the service no longer lists', function () {
    Agencia::factory()->create(['agencia' => 1, 'subagencia' => 0, 'localidad' => 'FONTANA', 'estado' => 'Activo']);
    Agencia::factory()->create(['agencia' => 2, 'subagencia' => 4, 'localidad' => 'CHARATA']);
    servicioDeAgencias([agenciaDelServicio(1, 0, 'RESISTENCIA', ['Estado' => 'Baja'])]);

    SincronizarAgencias::execute();

    expect(Agencia::query()->orderBy('agencia')->pluck('localidad', 'agencia')->all())->toBe([1 => 'RESISTENCIA', 2 => 'CHARATA'])
        ->and(Agencia::query()->where('agencia', 1)->value('estado'))->toBe('Baja');
});

it('fills the locality of tickets without one and keeps the one a ticket already has', function () {
    $sinLocalidad = ticketDelPuntoDeVenta(635, 3);
    $conLocalidad = ticketDelPuntoDeVenta(1, 0, 'LOCALIDAD AL CARGAR');
    $fueraDelCatalogo = ticketDelPuntoDeVenta(999, 99);
    $descartado = TicketPoceadaDescartado::create([
        ...collect($sinLocalidad->getAttributes())->only(TicketPoceadaDescartado::COLUMNAS)->all(),
        'id_ticket' => '000000000000999999',
    ]);
    servicioDeAgencias([agenciaDelServicio(635, 3, 'FONTANA'), agenciaDelServicio(1, 0, 'RESISTENCIA')]);

    $resultado = SincronizarAgencias::execute();

    expect($resultado['tickets_completados'])->toBe(1)
        ->and($sinLocalidad->refresh()->localidad)->toBe('FONTANA')
        ->and($conLocalidad->refresh()->localidad)->toBe('LOCALIDAD AL CARGAR')
        ->and($fueraDelCatalogo->refresh()->localidad)->toBeNull()
        ->and($descartado->refresh()->localidad)->toBe('FONTANA');
});

it('fills only the tickets of the given import', function () {
    Agencia::factory()->create(['agencia' => 635, 'subagencia' => 3, 'localidad' => 'FONTANA']);
    $deLaCarga = ticketDelPuntoDeVenta(635, 3);
    $deOtra = ticketDelPuntoDeVenta(635, 3);

    expect(SincronizarAgencias::completarTickets($deLaCarga->import_log_id))->toBe(1)
        ->and($deLaCarga->refresh()->localidad)->toBe('FONTANA')
        ->and($deOtra->refresh()->localidad)->toBeNull();
});

it('skips the entries with missing or invalid data', function () {
    servicioDeAgencias([
        agenciaDelServicio(1, 0, 'RESISTENCIA'),
        agenciaDelServicio(2, 0, '   '),
        agenciaDelServicio(3, 0, 'FONTANA', ['Agencia' => '3']),
        agenciaDelServicio(4, 100, 'FONTANA'),
        agenciaDelServicio(5, 0, 'FONTANA', ['Zona' => null]),
        'no es una agencia',
    ]);

    expect(SincronizarAgencias::execute())->toMatchArray(['agencias' => 1, 'omitidas' => 5])
        ->and(Agencia::query()->pluck('agencia')->all())->toBe([1]);
});

it('fails without touching the catalog when the service does not deliver the list', function (Closure $simular, string $mensaje) {
    Agencia::factory()->create(['agencia' => 1, 'subagencia' => 0, 'localidad' => 'FONTANA']);
    $simular();

    expect(fn () => SincronizarAgencias::execute())->toThrow(AgenciasNoDisponibles::class, $mensaje)
        ->and(Agencia::query()->pluck('localidad')->all())->toBe(['FONTANA']);
})->with([
    'sin configurar' => [fn () => config()->set('services.agencias.password', ''), 'Falta configurar el servicio de agencias'],
    'credenciales rechazadas' => [fn () => Http::fake([
        URL_DEL_SERVICIO.SincronizarAgencias::RUTA_TOKEN => Http::response(['error' => ['code' => '79', 'message' => 'Debe ingresar el nombre de usuario.']], 401),
    ]), 'El servicio de agencias rechazó el ingreso (HTTP 401: Debe ingresar el nombre de usuario.).'],
    'lista con error' => [fn () => servicioDeAgencias('', 500), 'El servicio de agencias no entregó la lista (HTTP 500).'],
    'algo que no es una lista' => [fn () => servicioDeAgencias(['Agencia' => 1]), 'devolvió algo que no es una lista'],
    'ninguna agencia válida' => [fn () => servicioDeAgencias([]), 'no devolvió ninguna agencia válida'],
    'sin conexión' => [fn () => Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out')), 'No se pudo conectar con el servicio de agencias.'],
]);

it('never shows the password or the token in its messages', function () {
    Http::fake([
        URL_DEL_SERVICIO.SincronizarAgencias::RUTA_TOKEN => Http::response(['access_token' => 'token-1']),
        URL_DEL_SERVICIO.SincronizarAgencias::RUTA_AGENCIAS => Http::response(['error' => ['message' => 'Token inválido']], 401),
    ]);

    try {
        SincronizarAgencias::execute();
    } catch (AgenciasNoDisponibles $e) {
        expect($e->getMessage())->not->toContain('clave-secreta')->not->toContain('token-1');

        return;
    }

    $this->fail('Se esperaba AgenciasNoDisponibles.');
});

it('reports how many points of sale the catalog has and when it was last updated', function () {
    expect(SincronizarAgencias::estado())->toBe(['cantidad' => 0, 'actualizadas_en' => null]);

    Agencia::factory()->create(['sincronizada_en' => '2026-12-21 10:00:00']);
    Agencia::factory()->create(['sincronizada_en' => '2026-12-22 08:30:00']);

    expect(SincronizarAgencias::estado())->toBe(['cantidad' => 2, 'actualizadas_en' => Carbon::parse('2026-12-22 08:30:00')->toISOString()]);
});

it('updates the agencies from the panel', function () {
    $this->actingAs(User::factory()->create());
    servicioDeAgencias([agenciaDelServicio(1, 0, 'RESISTENCIA'), agenciaDelServicio(2, 4, 'FONTANA')]);
    ticketDelPuntoDeVenta(2, 4);

    $this->from('/sorteo/1')
        ->post(route('agencias.sincronizar'))
        ->assertRedirect('/sorteo/1')
        ->assertSessionHas('status', 'Agencias actualizadas: 2. Tickets que recibieron su localidad: 1.');
});

it('tells the operator why the agencies could not be updated', function () {
    $this->actingAs(User::factory()->create());
    servicioDeAgencias('', 500);

    $this->from('/sorteo/1')
        ->post(route('agencias.sincronizar'))
        ->assertRedirect('/sorteo/1')
        ->assertSessionHas('error', 'No se pudieron actualizar las agencias. El servicio de agencias no entregó la lista (HTTP 500).');
});

it('requires a signed-in user to update the agencies', function () {
    Http::fake();

    $this->post(route('agencias.sincronizar'))->assertRedirect(route('login'));

    Http::assertNothingSent();
});

it('updates the agencies from the console', function () {
    servicioDeAgencias([agenciaDelServicio(1, 0, 'RESISTENCIA'), agenciaDelServicio(2, 0, '')]);

    $this->artisan('agencias:sincronizar')
        ->expectsOutput('Agencias y subagencias actualizadas: 1.')
        ->expectsOutput('Omitidas por datos incompletos: 1.')
        ->expectsOutput('Tickets que recibieron su localidad: 0.')
        ->assertSuccessful();
});

it('fails from the console when the service is not available', function () {
    config()->set('services.agencias.url', '');

    $this->artisan('agencias:sincronizar')
        ->expectsOutputToContain('Falta configurar el servicio de agencias')
        ->assertFailed();
});
