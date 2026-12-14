<?php

use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->administrador = User::factory()->administrador()->create(['name' => 'Administrador', 'email' => 'admin@lotcha.local']);
});

/**
 * Las cinco acciones de la sección, como las pide el panel, sobre una cuenta.
 *
 * @return array<string, Closure(User): array{0: string, 1: string, 2: array<string, mixed>}>
 */
function pedidosDeCuentas(): array
{
    return [
        'ver la lista' => fn (User $cuenta): array => ['get', route('cuentas.index'), []],
        'crear una cuenta' => fn (User $cuenta): array => ['postJson', route('cuentas.store'), ['email' => 'nueva@loteria.test', 'nombre' => 'Nueva']],
        'restablecer una contraseña' => fn (User $cuenta): array => ['postJson', route('cuentas.restablecer', $cuenta), []],
        'desactivar una cuenta' => fn (User $cuenta): array => ['post', route('cuentas.desactivar', $cuenta), []],
        'reactivar una cuenta' => fn (User $cuenta): array => ['post', route('cuentas.reactivar', $cuenta), []],
    ];
}

it('shows the accounts to the administrator, administrator first', function () {
    User::factory()->create(['name' => 'Beto', 'email' => 'beto@loteria.test']);
    User::factory()->withoutTwoFactor()->desactivada()->debeCambiarContrasena()->create(['name' => 'Ana', 'email' => 'ana@loteria.test']);

    $this->actingAs($this->administrador)
        ->get(route('cuentas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('cuentas/index')
            ->has('cuentas', 3)
            ->where('cuentas.0.correo', 'admin@lotcha.local')
            ->where('cuentas.0.es_administrador', true)
            ->where('cuentas.1.nombre', 'Ana')
            ->where('cuentas.1.debe_cambiar_contrasena', true)
            ->where('cuentas.1.dos_pasos', false)
            ->where('cuentas.1.desactivada_en', fn ($fecha) => $fecha !== null)
            ->where('cuentas.2.nombre', 'Beto')
            ->where('cuentas.2.dos_pasos', true)
            ->missing('cuentas.0.password'));
});

it('forbids every accounts action to a common operator', function (string $pedido) {
    $operador = User::factory()->create();
    $otra = User::factory()->desactivada()->create();
    $contrasenaDeOtra = $otra->password;

    [$metodo, $url, $datos] = pedidosDeCuentas()[$pedido]($otra);

    $this->actingAs($operador)->{$metodo}($url, $datos)->assertForbidden();

    expect(User::query()->count())->toBe(3)
        ->and($otra->refresh()->estaDesactivada())->toBeTrue()
        ->and($otra->password)->toBe($contrasenaDeOtra)
        ->and(RegistroAccion::query()->exists())->toBeFalse();
})->with(array_keys(pedidosDeCuentas()));

it('sends a guest to the login', function (string $pedido) {
    $otra = User::factory()->create();

    [$metodo, $url, $datos] = pedidosDeCuentas()[$pedido]($otra);
    $metodo = $metodo === 'postJson' ? 'post' : $metodo;

    $this->{$metodo}($url, $datos)->assertRedirect(route('login'));

    expect(RegistroAccion::query()->exists())->toBeFalse();
})->with(array_keys(pedidosDeCuentas()));

it('hides the section from a common operator', function () {
    $operador = User::factory()->create();

    $this->actingAs($operador)
        ->get(route('sorteo'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.es_administrador', false));

    $this->actingAs($this->administrador)
        ->get(route('sorteo'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.es_administrador', true));
});

it('creates an account and returns its password once', function () {
    $respuesta = $this->actingAs($this->administrador)
        ->postJson(route('cuentas.store'), ['email' => '  Nueva@Loteria.TEST ', 'nombre' => ' Nueva Operadora '])
        ->assertCreated()
        ->assertJsonPath('cuenta.correo', 'nueva@loteria.test')
        ->assertJsonPath('cuenta.nombre', 'Nueva Operadora')
        ->assertJsonPath('message', 'Cuenta creada. Entrega la contraseña por un medio seguro: no se vuelve a mostrar.');

    $contrasena = $respuesta->json('contrasena');
    $cuenta = User::query()->where('email', 'nueva@loteria.test')->sole();

    expect(Hash::check($contrasena, $cuenta->password))->toBeTrue()
        ->and($cuenta->debe_cambiar_contrasena)->toBeTrue()
        ->and(RegistroAccion::query()->sole()->user_id)->toBe($this->administrador->id);

    auth()->logout();

    $this->post(route('login.store'), ['email' => 'nueva@loteria.test', 'password' => $contrasena]);

    $this->assertAuthenticatedAs($cuenta);
    $this->get(route('sorteo'))->assertRedirect(route('contrasena.cambiar'));
});

it('rejects an email that already has an account', function () {
    User::factory()->create(['email' => 'repetida@loteria.test']);

    $this->actingAs($this->administrador)
        ->postJson(route('cuentas.store'), ['email' => 'Repetida@loteria.test', 'nombre' => 'Otra'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'Ya existe una cuenta con ese correo.']);

    expect(User::query()->count())->toBe(2);
});

it('validates the new account', function (array $datos, string $campo) {
    $this->actingAs($this->administrador)
        ->postJson(route('cuentas.store'), $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(User::query()->count())->toBe(1);
})->with([
    'sin correo' => [['nombre' => 'Ana'], 'email'],
    'correo inválido' => [['email' => 'no-es-un-correo', 'nombre' => 'Ana'], 'email'],
    'sin nombre' => [['email' => 'ana@loteria.test', 'nombre' => '   '], 'nombre'],
    'nombre largo' => [['email' => 'ana@loteria.test', 'nombre' => str_repeat('a', 256)], 'nombre'],
]);

it('resets a password and returns the new one once', function () {
    $cuenta = User::factory()->create();

    $respuesta = $this->actingAs($this->administrador)
        ->postJson(route('cuentas.restablecer', $cuenta), ['quitar_dos_pasos' => true])
        ->assertOk()
        ->assertJsonPath('message', 'Contraseña restablecida. Entrégala por un medio seguro: no se vuelve a mostrar.');

    $cuenta->refresh();

    expect(Hash::check($respuesta->json('contrasena'), $cuenta->password))->toBeTrue()
        ->and($cuenta->debe_cambiar_contrasena)->toBeTrue()
        ->and($cuenta->two_factor_confirmed_at)->toBeNull()
        ->and(RegistroAccion::query()->sole()->detalle['sin_dos_pasos'])->toBeTrue();
});

it('keeps two-factor authentication when resetting unless asked', function () {
    $cuenta = User::factory()->create();

    $this->actingAs($this->administrador)
        ->postJson(route('cuentas.restablecer', $cuenta))
        ->assertOk();

    expect($cuenta->refresh()->two_factor_confirmed_at)->not->toBeNull();
});

it('does not reset the administrator own password from the list', function () {
    $contrasena = $this->administrador->password;

    $this->actingAs($this->administrador)
        ->postJson(route('cuentas.restablecer', $this->administrador))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cuenta' => 'Para cambiar tu contraseña usa Ajustes > Contraseña.']);

    expect($this->administrador->refresh()->password)->toBe($contrasena);
});

it('does not reset the password of a deactivated account', function () {
    $cuenta = User::factory()->desactivada()->create();

    $this->actingAs($this->administrador)
        ->postJson(route('cuentas.restablecer', $cuenta))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cuenta' => 'La cuenta está desactivada: reactívala antes de restablecer la contraseña.']);

    expect(RegistroAccion::query()->exists())->toBeFalse();
});

it('deactivates and reactivates an account', function () {
    $cuenta = User::factory()->create();

    $this->actingAs($this->administrador)
        ->from(route('cuentas.index'))
        ->post(route('cuentas.desactivar', $cuenta))
        ->assertRedirect(route('cuentas.index'))
        ->assertSessionHas('success', "Cuenta de {$cuenta->name} desactivada.");

    expect($cuenta->refresh()->estaDesactivada())->toBeTrue();

    $this->actingAs($this->administrador)
        ->from(route('cuentas.index'))
        ->post(route('cuentas.reactivar', $cuenta))
        ->assertRedirect(route('cuentas.index'))
        ->assertSessionHas('success', "Cuenta de {$cuenta->name} reactivada.");

    expect($cuenta->refresh()->estaDesactivada())->toBeFalse()
        ->and(RegistroAccion::query()->orderBy('id')->pluck('tipo')->all())
        ->toBe([RegistroAccion::CUENTA_DESACTIVADA, RegistroAccion::CUENTA_REACTIVADA]);
});

it('does not let the administrator deactivate itself', function () {
    $this->actingAs($this->administrador)
        ->from(route('cuentas.index'))
        ->post(route('cuentas.desactivar', $this->administrador))
        ->assertRedirect(route('cuentas.index'))
        ->assertSessionHasErrors(['cuenta' => 'La cuenta del administrador no se puede desactivar.']);

    expect($this->administrador->refresh()->estaDesactivada())->toBeFalse();
});

it('keeps the public registration closed', function () {
    $this->get('/register')->assertNotFound();
    $this->actingAs($this->administrador)->get('/register')->assertNotFound();
});
