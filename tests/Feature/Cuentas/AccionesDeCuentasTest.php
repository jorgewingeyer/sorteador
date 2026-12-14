<?php

use App\Actions\Cuentas\CrearCuenta;
use App\Actions\Cuentas\DesactivarCuenta;
use App\Actions\Cuentas\ReactivarCuenta;
use App\Actions\Cuentas\RestablecerContrasena;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Sesiones abiertas de las cuentas indicadas, guardadas en la base como en producción.
 */
function abrirSesiones(User ...$cuentas): void
{
    config(['session.driver' => 'database']);

    foreach ($cuentas as $cuenta) {
        DB::table('sessions')->insert(['id' => "sesion-{$cuenta->id}", 'user_id' => $cuenta->id, 'payload' => '', 'last_activity' => time()]);
    }
}

it('creates an account that must change its generated password', function () {
    $administrador = User::factory()->administrador()->create();

    ['cuenta' => $cuenta, 'contrasena' => $contrasena] = CrearCuenta::execute('  Ana@Loteria.TEST ', ' Ana Operadora ', $administrador);

    expect($cuenta->email)->toBe('ana@loteria.test')
        ->and($cuenta->name)->toBe('Ana Operadora')
        ->and($cuenta->email_verified_at)->not->toBeNull()
        ->and($cuenta->debe_cambiar_contrasena)->toBeTrue()
        ->and($cuenta->es_administrador)->toBeFalse()
        ->and(Hash::check($contrasena, $cuenta->password))->toBeTrue()
        ->and(strlen($contrasena))->toBe(24)
        ->and($contrasena)->toMatch('/^[A-Za-z0-9]+$/');

    $registro = RegistroAccion::query()->sole();

    expect($registro->tipo)->toBe(RegistroAccion::CUENTA_CREADA)
        ->and($registro->user_id)->toBe($administrador->id)
        ->and($registro->cuenta_id)->toBe($cuenta->id)
        ->and($registro->detalle)->toBe(['correo' => 'ana@loteria.test', 'nombre' => 'Ana Operadora', 'origen' => 'panel'])
        ->and(json_encode($registro->detalle))->not->toContain($contrasena);
});

it('records an account created from the console without a user', function () {
    ['cuenta' => $cuenta] = CrearCuenta::execute('consola@loteria.test', 'Desde Consola', null);

    $registro = RegistroAccion::query()->sole();

    expect($registro->user_id)->toBeNull()
        ->and($registro->cuenta_id)->toBe($cuenta->id)
        ->and($registro->detalle['origen'])->toBe('consola');
});

it('creates the administrator only when there is none', function () {
    ['cuenta' => $administrador] = CrearCuenta::execute('admin@lotcha.local', 'Administrador', null, administrador: true);

    expect($administrador->es_administrador)->toBeTrue();

    expect(fn () => CrearCuenta::execute('otro@lotcha.local', 'Otro', null, administrador: true))
        ->toThrow(ValidationException::class, 'Ya existe un administrador.');

    expect(User::query()->count())->toBe(1);
});

it('resets a password, closes only that account sessions and asks for a new one', function () {
    $administrador = User::factory()->administrador()->create();
    $cuenta = User::factory()->create(['password' => 'contrasena-vieja', 'remember_token' => 'token']);
    $otra = User::factory()->create();
    abrirSesiones($cuenta, $otra);

    $contrasena = RestablecerContrasena::execute($cuenta, $administrador);

    $cuenta->refresh();

    expect(Hash::check($contrasena, $cuenta->password))->toBeTrue()
        ->and(Hash::check('contrasena-vieja', $cuenta->password))->toBeFalse()
        ->and($cuenta->remember_token)->toBeNull()
        ->and($cuenta->debe_cambiar_contrasena)->toBeTrue()
        ->and($cuenta->two_factor_confirmed_at)->not->toBeNull()
        ->and(DB::table('sessions')->pluck('user_id')->all())->toBe([$otra->id]);

    $registro = RegistroAccion::query()->sole();

    expect($registro->tipo)->toBe(RegistroAccion::CONTRASENA_RESTABLECIDA)
        ->and($registro->user_id)->toBe($administrador->id)
        ->and($registro->cuenta_id)->toBe($cuenta->id)
        ->and($registro->detalle['origen'])->toBe('panel')
        ->and($registro->detalle['sin_dos_pasos'])->toBeFalse();
});

it('removes two-factor authentication when asked', function () {
    $cuenta = User::factory()->create();

    RestablecerContrasena::execute($cuenta, null, quitarDosPasos: true);

    $cuenta->refresh();

    expect($cuenta->two_factor_secret)->toBeNull()
        ->and($cuenta->two_factor_recovery_codes)->toBeNull()
        ->and($cuenta->two_factor_confirmed_at)->toBeNull()
        ->and(RegistroAccion::query()->sole()->detalle)->toMatchArray(['origen' => 'consola', 'sin_dos_pasos' => true]);
});

it('deactivates an account and closes its sessions', function () {
    $administrador = User::factory()->administrador()->create();
    $cuenta = User::factory()->create();
    abrirSesiones($cuenta, $administrador);

    DesactivarCuenta::execute($cuenta, $administrador);

    expect($cuenta->refresh()->estaDesactivada())->toBeTrue()
        ->and(DB::table('sessions')->pluck('user_id')->all())->toBe([$administrador->id]);

    $registro = RegistroAccion::query()->sole();

    expect($registro->tipo)->toBe(RegistroAccion::CUENTA_DESACTIVADA)
        ->and($registro->user_id)->toBe($administrador->id)
        ->and($registro->cuenta_id)->toBe($cuenta->id);
});

it('refuses to deactivate the administrator', function () {
    $administrador = User::factory()->administrador()->create();

    expect(fn () => DesactivarCuenta::execute($administrador, $administrador))
        ->toThrow(ValidationException::class, 'La cuenta del administrador no se puede desactivar.');

    expect($administrador->refresh()->estaDesactivada())->toBeFalse()
        ->and(RegistroAccion::query()->exists())->toBeFalse();
});

it('refuses to deactivate an account twice', function () {
    $administrador = User::factory()->administrador()->create();
    $cuenta = User::factory()->desactivada()->create();

    expect(fn () => DesactivarCuenta::execute($cuenta, $administrador))
        ->toThrow(ValidationException::class, 'La cuenta ya está desactivada.');

    expect(RegistroAccion::query()->exists())->toBeFalse();
});

it('reactivates a deactivated account', function () {
    $administrador = User::factory()->administrador()->create();
    $cuenta = User::factory()->desactivada()->create();

    ReactivarCuenta::execute($cuenta, $administrador);

    expect($cuenta->refresh()->estaDesactivada())->toBeFalse();

    $registro = RegistroAccion::query()->sole();

    expect($registro->tipo)->toBe(RegistroAccion::CUENTA_REACTIVADA)
        ->and($registro->user_id)->toBe($administrador->id)
        ->and($registro->cuenta_id)->toBe($cuenta->id);
});

it('refuses to reactivate an active account', function () {
    $administrador = User::factory()->administrador()->create();
    $cuenta = User::factory()->create();

    expect(fn () => ReactivarCuenta::execute($cuenta, $administrador))
        ->toThrow(ValidationException::class, 'La cuenta ya está activa.');

    expect(RegistroAccion::query()->exists())->toBeFalse();
});
