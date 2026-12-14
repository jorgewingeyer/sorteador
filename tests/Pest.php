<?php

use App\Actions\Sorteo\ExecuteSorteoAction;
use App\Contracts\RandomizerContract;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\ImportLog;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/LineasPoceada.php';

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)->in('Feature');

/*
 * RefreshDatabase envuelve cada prueba en una transacción que nunca se confirma. Las pruebas de concurrencia
 * (sus procesos hijos no verían esos datos) y las de migraciones (arman el esquema ellas mismas) no la usan.
 */
pest()->use(RefreshDatabase::class)->in(...array_values(array_filter(
    glob(__DIR__.'/Feature/*') ?: [],
    fn (string $ruta): bool => ! in_array(basename($ruta), ['Concurrencia', 'Migraciones'], true),
)));

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Sorteo activo con padrón completo y una instancia pendiente con premios.
 *
 * @param  array<int, int>  $cantidades  Cantidad de cada premio, por posición
 * @param  array<int, string>  $cartones
 * @return object{sorteo: Sorteo, instancia: InstanciaSorteo, import: ImportLog, premios: array<int, PremioInstancia>}
 */
function crearSorteo(array $cantidades = [1], array $cartones = ['1001', '1002', '1003']): object
{
    $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10, 'is_active' => true]);
    $instancia = InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => 'Instancia 1',
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    $import = crearImport($sorteo, $cartones);

    $premios = [];
    foreach ($cantidades as $indice => $cantidad) {
        $premios[] = PremioInstancia::create([
            'instancia_sorteo_id' => $instancia->id,
            'premio_id' => Premio::create(['nombre' => 'Premio '.($indice + 1)])->id,
            'posicion' => $indice + 1,
            'cantidad' => $cantidad,
        ]);
    }

    return (object) compact('sorteo', 'instancia', 'import', 'premios');
}

/**
 * Importación completa con un titular por cartón.
 *
 * @param  array<int, string>  $cartones
 */
function crearImport(Sorteo $sorteo, array $cartones, string $prefijoDni = 'dni'): ImportLog
{
    $import = ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'padron.csv',
        'total_rows' => count($cartones),
        'status' => ImportStatus::Completada,
    ]);

    foreach ($cartones as $carton) {
        Inscripto::create([
            'sorteo_id' => $sorteo->id,
            'import_log_id' => $import->id,
            'dni' => "{$prefijoDni}-{$carton}",
            'full_name' => "Titular {$carton}",
            'carton_number' => $carton,
        ]);
    }

    return $import;
}

/**
 * Reemplaza el azar por un índice fijo, solo para que el test sea determinista. Falla si el sorteo pide un
 * rango que no empieza en 0 o que no contiene el índice: así un error en el rango no pasa inadvertido.
 */
function fijarIndiceSorteado(int $indice): void
{
    app()->bind(RandomizerContract::class, fn () => new class($indice) implements RandomizerContract
    {
        public function __construct(private int $indice) {}

        public function randomInt(int $min, int $max): int
        {
            if ($min !== 0 || $this->indice < 0 || $this->indice > $max) {
                throw new LogicException("El índice fijado ({$this->indice}) no está en el rango pedido [{$min}, {$max}]: el sorteo pide un índice de la lista, desde 0.");
            }

            return $this->indice;
        }
    });
}

/**
 * @return array<string, mixed>
 */
function sortear(InstanciaSorteo $instancia): array
{
    return app(ExecuteSorteoAction::class)->execute($instancia->id);
}
