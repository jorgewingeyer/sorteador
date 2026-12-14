<?php

use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

it('marks admin@lotcha.local as the administrator when migrating', function () {
    $administrador = User::factory()->create(['email' => 'admin@lotcha.local']);
    $operador = User::factory()->create(['email' => 'operador@lotcha.local']);

    $migracion = require database_path('migrations/2026_12_14_150000_add_administracion_de_cuentas.php');
    $migracion->down();
    $migracion->up();

    expect($administrador->refresh()->es_administrador)->toBeTrue()
        ->and($administrador->debe_cambiar_contrasena)->toBeFalse()
        ->and($administrador->desactivada_en)->toBeNull()
        ->and($operador->refresh()->es_administrador)->toBeFalse();
});

it('does not mark anyone when admin@lotcha.local does not exist', function () {
    $operador = User::factory()->create();

    $migracion = require database_path('migrations/2026_12_14_150000_add_administracion_de_cuentas.php');
    $migracion->down();
    $migracion->up();

    expect(User::query()->where('es_administrador', true)->exists())->toBeFalse()
        ->and($operador->refresh()->es_administrador)->toBeFalse();
});

it('allows only one administrator', function () {
    User::factory()->administrador()->create();

    expect(fn () => User::factory()->administrador()->create())->toThrow(QueryException::class);
});

it('lets only an active administrator manage accounts', function () {
    $operador = User::factory()->create();
    $administrador = User::factory()->administrador()->create();

    expect(Gate::forUser($operador)->allows('administrar', User::class))->toBeFalse()
        ->and(Gate::forUser($administrador)->allows('administrar', User::class))->toBeTrue();

    $administrador->forceFill(['desactivada_en' => now()])->save();

    expect(Gate::forUser($administrador->refresh())->allows('administrar', User::class))->toBeFalse();
});

it('records which account an action affected', function () {
    $cuenta = User::factory()->desactivada()->create();

    $registro = RegistroAccion::create([
        'tipo' => RegistroAccion::CUENTA_DESACTIVADA,
        'cuenta_id' => $cuenta->id,
    ]);

    expect($registro->cuenta->is($cuenta))->toBeTrue()
        ->and($cuenta->estaDesactivada())->toBeTrue();
});
