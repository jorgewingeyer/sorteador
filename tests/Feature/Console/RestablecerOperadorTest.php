<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Corre el comando y devuelve la contraseña que mostró.
 *
 * @param  array<string, mixed>  $opciones
 */
function restablecerOperador(string $email, array $opciones = []): string
{
    expect(Artisan::call('operadores:restablecer', ['email' => $email, ...$opciones]))->toBe(0);

    expect(preg_match('/^Contraseña: (\S+)$/m', Artisan::output(), $coincidencia))->toBe(1);

    return $coincidencia[1];
}

it('replaces the password with a random one shown once, and the old one stops working', function () {
    $operador = User::factory()->withoutTwoFactor()->create(['email' => 'ana@loteria.test', 'password' => 'vieja-contrasena', 'remember_token' => 'token-viejo']);

    $contrasena = restablecerOperador('ANA@loteria.test ');

    $operador->refresh();

    expect(Hash::check($contrasena, $operador->password))->toBeTrue()
        ->and(Hash::check('vieja-contrasena', $operador->password))->toBeFalse()
        ->and(strlen($contrasena))->toBe(24)
        ->and($operador->remember_token)->toBeNull();

    $this->post(route('login.store'), ['email' => 'ana@loteria.test', 'password' => $contrasena]);

    $this->assertAuthenticatedAs($operador);
});

it('closes the open sessions of the operator only', function () {
    config(['session.driver' => 'database']);
    $operador = User::factory()->create(['email' => 'ana@loteria.test']);
    $otro = User::factory()->create();

    foreach ([$operador, $otro] as $indice => $usuario) {
        DB::table('sessions')->insert(['id' => "sesion-{$indice}", 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => time()]);
    }

    restablecerOperador('ana@loteria.test');

    expect(DB::table('sessions')->pluck('user_id')->all())->toBe([$otro->id]);
});

it('keeps two-factor authentication unless asked to remove it', function () {
    $operador = User::factory()->create(['email' => 'ana@loteria.test']);

    restablecerOperador('ana@loteria.test');

    expect($operador->refresh()->two_factor_confirmed_at)->not->toBeNull();

    restablecerOperador('ana@loteria.test', ['--quitar-2fa' => true]);

    $operador->refresh();

    expect($operador->two_factor_secret)->toBeNull()
        ->and($operador->two_factor_recovery_codes)->toBeNull()
        ->and($operador->two_factor_confirmed_at)->toBeNull();
});

it('fails for an unknown email without touching anyone', function () {
    $operador = User::factory()->create(['password' => 'contrasena']);

    expect(Artisan::call('operadores:restablecer', ['email' => 'nadie@loteria.test']))->toBe(1)
        ->and(Artisan::output())->toContain('No existe un operador con ese correo.')
        ->and(Hash::check('contrasena', $operador->refresh()->password))->toBeTrue();
});
