<?php

use Illuminate\Container\Container;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Support\Facades\Facade;
use Tests\TestCase;

/**
 * Corre la función con las variables de entorno dadas y deja las anteriores como estaban.
 *
 * @param  array<string, string>  $variables
 */
function conVariablesDeEntorno(array $variables, Closure $funcion): mixed
{
    $anteriores = [];

    foreach ($variables as $nombre => $valor) {
        $anteriores[$nombre] = [$_SERVER[$nombre] ?? null, $_ENV[$nombre] ?? null, getenv($nombre)];
        $_SERVER[$nombre] = $_ENV[$nombre] = $valor;
        putenv("{$nombre}={$valor}");
    }

    try {
        return $funcion();
    } finally {
        foreach ($anteriores as $nombre => [$server, $env, $putenv]) {
            if ($server === null) {
                unset($_SERVER[$nombre]);
            } else {
                $_SERVER[$nombre] = $server;
            }

            if ($env === null) {
                unset($_ENV[$nombre]);
            } else {
                $_ENV[$nombre] = $env;
            }

            putenv($putenv === false ? $nombre : "{$nombre}={$putenv}");
        }
    }
}

/**
 * Intenta crear la aplicación como lo hace cada prueba de Feature y devuelve el mensaje con que se rechazó, o
 * null. Después deja los manejadores de errores y las fachadas como estaban antes de crearla.
 */
function rechazoAlCrearLaAplicacion(PHPUnit\Framework\TestCase $prueba): ?string
{
    try {
        (new class('crearAplicacion') extends TestCase {})->createApplication();

        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    } finally {
        HandleExceptions::flushState($prueba);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
    }
}

it('accepts the test databases', function (string $baseDeDatos) {
    TestCase::exigirEntornoDePruebas(configuracionCacheada: false, entorno: 'testing', baseDeDatos: $baseDeDatos);

    expect(true)->toBeTrue();
})->with([
    'sqlite en memoria' => [':memory:'],
    'postgres de la ci' => ['testing'],
    'nombre con test' => ['sorteador_test'],
    'archivo sqlite de pruebas' => ['/var/app/database/testing.sqlite'],
    'descartable de revisión' => ['sorteador_rev_ci_x'],
]);

it('refuses a database that is not for tests', function (string $baseDeDatos) {
    expect(fn () => TestCase::exigirEntornoDePruebas(configuracionCacheada: false, entorno: 'testing', baseDeDatos: $baseDeDatos))
        ->toThrow(RuntimeException::class, "no corren contra la base '{$baseDeDatos}'");
})->with([
    'la base real' => ['sorteador'],
    'vacía' => [''],
    'archivo sqlite del proyecto' => ['/var/app/database/database.sqlite'],
    'test solo en la carpeta' => ['/var/tests/database.sqlite'],
    'prefijo sin guion bajo' => ['sorteador_revision'],
    'otra base' => ['produccion'],
]);

it('refuses another environment', function (string $entorno) {
    expect(fn () => TestCase::exigirEntornoDePruebas(configuracionCacheada: false, entorno: $entorno, baseDeDatos: ':memory:'))
        ->toThrow(RuntimeException::class, "no en '{$entorno}'");
})->with(['local', 'production', 'staging', '']);

it('refuses a cached configuration, whatever the environment and database', function () {
    expect(fn () => TestCase::exigirEntornoDePruebas(configuracionCacheada: true, entorno: 'testing', baseDeDatos: ':memory:'))
        ->toThrow(RuntimeException::class, 'config:clear');
});

it('aborts creating the application before any test can migrate the real database', function () {
    $rechazo = conVariablesDeEntorno(
        ['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'sorteador', 'DB_URL' => ''],
        fn () => rechazoAlCrearLaAplicacion($this),
    );

    expect($rechazo)->toContain("no corren contra la base 'sorteador'");
});

it('also reads the database name from DB_URL', function () {
    $rechazo = conVariablesDeEntorno(
        ['DB_CONNECTION' => 'pgsql', 'DB_URL' => 'pgsql://usuario:clave@127.0.0.1:5432/sorteador'],
        fn () => rechazoAlCrearLaAplicacion($this),
    );

    expect($rechazo)->toContain("no corren contra la base 'sorteador'");
});

it('aborts creating the application outside the testing environment', function () {
    $rechazo = conVariablesDeEntorno(['APP_ENV' => 'local'], fn () => rechazoAlCrearLaAplicacion($this));

    expect($rechazo)->toContain("no en 'local'");
});

it('creates the application with the configuration of phpunit.xml', function () {
    expect(rechazoAlCrearLaAplicacion($this))->toBeNull();
});
