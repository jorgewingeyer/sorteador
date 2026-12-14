<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Crea la aplicación y, antes de que ninguna prueba migre o borre datos, verifica que corra contra
     * una base de pruebas.
     *
     * @throws RuntimeException Si la configuración está cacheada, el entorno no es 'testing' o la base no es de pruebas.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $conexion = (string) $app['config']->get('database.default');
        $configuracion = (new ConfigurationUrlParser)->parseConfiguration((array) $app['config']->get("database.connections.{$conexion}", []));

        self::exigirEntornoDePruebas(
            configuracionCacheada: $app->configurationIsCached(),
            entorno: (string) $app->environment(),
            baseDeDatos: (string) ($configuracion['database'] ?? ''),
        );

        return $app;
    }

    /**
     * Rechaza correr las pruebas con la configuración cacheada (ignora phpunit.xml y puede apuntar a la
     * base real), fuera del entorno 'testing' o contra una base que no sea de pruebas: ':memory:', un
     * nombre que contenga 'test' o una base descartable 'sorteador_rev_*'.
     *
     * @throws RuntimeException
     */
    public static function exigirEntornoDePruebas(bool $configuracionCacheada, string $entorno, string $baseDeDatos): void
    {
        if ($configuracionCacheada) {
            throw new RuntimeException('La configuración está cacheada: las pruebas ignorarían phpunit.xml. Ejecute "php artisan config:clear" antes de correrlas.');
        }

        if ($entorno !== 'testing') {
            throw new RuntimeException("Las pruebas solo corren en el entorno 'testing', no en '{$entorno}'.");
        }

        $esBaseDePruebas = $baseDeDatos === ':memory:'
            || str_contains(strtolower(basename($baseDeDatos)), 'test')
            || str_starts_with($baseDeDatos, 'sorteador_rev_');

        if (! $esBaseDePruebas) {
            throw new RuntimeException("Las pruebas no corren contra la base '{$baseDeDatos}': use ':memory:', una base cuyo nombre contenga 'test' o una descartable 'sorteador_rev_*'.");
        }
    }
}
