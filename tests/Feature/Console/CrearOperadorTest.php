<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

/**
 * Corre el comando y devuelve la contraseña que mostró.
 */
function crearOperador(string $email, string $nombre): string
{
    expect(Artisan::call('operadores:crear', ['email' => $email, 'nombre' => $nombre]))->toBe(0);

    expect(preg_match('/^Contraseña: (\S+)$/m', Artisan::output(), $coincidencia))->toBe(1);

    return $coincidencia[1];
}

it('creates an operator with a strong random password shown once', function () {
    $contrasena = crearOperador('operadora@loteria.test', 'Ana Operadora');

    $operadora = User::query()->where('email', 'operadora@loteria.test')->sole();

    expect($operadora->name)->toBe('Ana Operadora')
        ->and($operadora->email_verified_at)->not->toBeNull()
        ->and(Hash::check($contrasena, $operadora->password))->toBeTrue()
        ->and(strlen($contrasena))->toBe(24)
        ->and($contrasena)->toMatch('/[a-z]/')
        ->and($contrasena)->toMatch('/[A-Z]/')
        ->and($contrasena)->toMatch('/[0-9]/');
});

it('lets the new operator sign in with the password it showed', function () {
    $contrasena = crearOperador('operador@loteria.test', 'Beto Operador');

    $this->post(route('login.store'), ['email' => 'operador@loteria.test', 'password' => $contrasena]);

    $this->assertAuthenticatedAs(User::query()->where('email', 'operador@loteria.test')->sole());
});

it('gives each operator a different password', function () {
    expect(crearOperador('uno@loteria.test', 'Uno'))->not->toBe(crearOperador('dos@loteria.test', 'Dos'));
});

it('stores the email in lowercase, as the login expects', function () {
    crearOperador('  Mayusculas@Loteria.TEST ', 'Carla');

    expect(User::query()->where('email', 'mayusculas@loteria.test')->exists())->toBeTrue();
});

it('rejects an invalid email', function () {
    $this->artisan('operadores:crear', ['email' => 'no-es-un-correo', 'nombre' => 'Nadie'])
        ->expectsOutputToContain('El campo correo electrónico debe ser una dirección de correo válida.')
        ->doesntExpectOutputToContain('Contraseña:')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
});

it('rejects an email that already has an operator and keeps its password', function () {
    $existente = User::factory()->create(['email' => 'repetido@loteria.test']);

    $this->artisan('operadores:crear', ['email' => 'Repetido@loteria.test', 'nombre' => 'Otro'])
        ->expectsOutputToContain('Ya existe un operador con ese correo.')
        ->doesntExpectOutputToContain('Contraseña:')
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
    expect(Hash::check('password', $existente->refresh()->password))->toBeTrue();
});

it('requires a name', function () {
    $this->artisan('operadores:crear', ['email' => 'sin-nombre@loteria.test', 'nombre' => '   '])
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
});
