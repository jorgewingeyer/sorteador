<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Sorteo\ExecuteSorteoAction;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\TicketPoceada;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/*
 * Pruebas de concurrencia: varios procesos (pcntl_fork) con su propia conexión a PostgreSQL hacen a la vez
 * lo que harían varias pestañas o computadoras. Los datos de preparación se confirman (DatabaseTruncation,
 * no RefreshDatabase), porque los procesos hijos no ven lo que no está confirmado. El turno se guarda en el
 * cache 'database', compartido por todos los procesos.
 */

pest()->use(DatabaseTruncation::class);

beforeEach(function () {
    config(['cache.default' => 'database']);
});

afterAll(function () {
    RefreshDatabaseState::$migrated = false;
});

/** Tope de tiempo de cada corrida de procesos simultáneos: si se supera, hay una espera sin fin o un interbloqueo. */
const SEGUNDOS_MAXIMOS_POR_CORRIDA = 30;

/**
 * Corre cada tarea en un proceso hijo propio, con su propia conexión a la base, y devuelve lo que informó
 * cada una. Los hijos se conectan, avisan que están listos y esperan la largada, así empiezan a la vez. Si
 * alguno no termina antes del tope, se los mata y la prueba falla.
 *
 * @param  array<int|string, Closure(): mixed>  $tareas
 * @return array<int|string, array{ok: bool, valor: mixed, error: ?string, clase: ?string, sqlstate: ?string}>
 */
function enProcesosSimultaneos(array $tareas, int $segundosMaximos = SEGUNDOS_MAXIMOS_POR_CORRIDA): array
{
    if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
        throw new RuntimeException('Las pruebas de concurrencia necesitan las extensiones pcntl y posix.');
    }

    foreach (array_keys(DB::getConnections()) as $conexion) {
        DB::disconnect($conexion);
    }

    $hijos = [];

    foreach ($tareas as $clave => $tarea) {
        $canales = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

        if ($canales === false) {
            throw new RuntimeException('No se pudo crear el canal con el proceso hijo.');
        }

        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('No se pudo crear el proceso hijo.');
        }

        if ($pid === 0) {
            fclose($canales[0]);
            correrComoHijo($canales[1], $tarea, $segundosMaximos);
        }

        fclose($canales[1]);
        $hijos[$clave] = ['pid' => $pid, 'canal' => $canales[0], 'salida' => '', 'cerrado' => false];
    }

    $limite = microtime(true) + $segundosMaximos;

    try {
        leerDeLosHijos($hijos, $limite, $segundosMaximos, fn (array $hijo): bool => $hijo['cerrado'] || $hijo['salida'] !== '');

        foreach ($hijos as $hijo) {
            if (! $hijo['cerrado']) {
                @fwrite($hijo['canal'], 'Y');
            }
        }

        leerDeLosHijos($hijos, $limite, $segundosMaximos, fn (array $hijo): bool => $hijo['cerrado']);
    } finally {
        foreach ($hijos as $hijo) {
            if (! $hijo['cerrado']) {
                posix_kill($hijo['pid'], SIGKILL);
            }

            pcntl_waitpid($hijo['pid'], $estado);
            fclose($hijo['canal']);
        }
    }

    return array_map(function (array $hijo): array {
        $resultado = $hijo['salida'] === '' ? false : @unserialize(substr($hijo['salida'], 1));

        return is_array($resultado)
            ? $resultado
            : ['ok' => false, 'valor' => null, 'error' => 'El proceso hijo terminó sin informar un resultado.', 'clase' => null, 'sqlstate' => null];
    }, $hijos);
}

/**
 * Lee lo que escriben los hijos hasta que todos cumplan la condición. Falla la prueba si antes se llega al límite
 * (el de la corrida, $segundosMaximos después de largar los procesos).
 *
 * @param  array<int|string, array{pid: int, canal: resource, salida: string, cerrado: bool}>  $hijos
 * @param  Closure(array{pid: int, canal: resource, salida: string, cerrado: bool}): bool  $hasta
 */
function leerDeLosHijos(array &$hijos, float $limite, int $segundosMaximos, Closure $hasta): void
{
    while (! collect($hijos)->every($hasta)) {
        $restante = $limite - microtime(true);

        if ($restante <= 0) {
            test()->fail("Los procesos simultáneos no terminaron antes del tope de {$segundosMaximos} s: hay una espera sin fin o un interbloqueo.");
        }

        $lectura = array_column(array_filter($hijos, fn (array $hijo): bool => ! $hijo['cerrado']), 'canal');
        $escritura = $excepciones = null;

        if (stream_select($lectura, $escritura, $excepciones, (int) $restante, (int) (fmod($restante, 1) * 1_000_000)) === false) {
            throw new RuntimeException('No se pudo esperar a los procesos hijos.');
        }

        foreach ($hijos as $clave => $hijo) {
            if (! in_array($hijo['canal'], $lectura, true)) {
                continue;
            }

            $datos = fread($hijo['canal'], 65536);

            if ($datos === '' || $datos === false) {
                $hijos[$clave]['cerrado'] = true;
            } else {
                $hijos[$clave]['salida'] .= $datos;
            }
        }
    }
}

/**
 * Lo que hace cada proceso hijo: abre su propia conexión, avisa que está listo, espera la largada, corre la
 * tarea, informa el resultado y termina sin correr destructores ni funciones de cierre de la prueba.
 *
 * @param  resource  $canal
 */
function correrComoHijo($canal, Closure $tarea, int $segundosMaximos): never
{
    $listo = false;

    try {
        DB::purge();
        app('cache')->forgetDriver();
        DB::statement("SET lock_timeout = '".($segundosMaximos - 5)."s'");

        fwrite($canal, 'L');
        $listo = true;
        fread($canal, 1);

        try {
            $resultado = ['ok' => true, 'valor' => $tarea(), 'error' => null, 'clase' => null, 'sqlstate' => null];
        } catch (Throwable $e) {
            $resultado = [
                'ok' => false,
                'valor' => null,
                'error' => $e->getMessage(),
                'clase' => $e::class,
                'sqlstate' => $e instanceof QueryException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : null,
            ];
        }

        fwrite($canal, serialize($resultado));
    } catch (Throwable $e) {
        @fwrite($canal, ($listo ? '' : 'L').serialize(['ok' => false, 'valor' => null, 'error' => 'Falla del proceso hijo: '.$e->getMessage(), 'clase' => $e::class, 'sqlstate' => null]));
    } finally {
        rescue(fn () => DB::disconnect(), report: false);
        fclose($canal);
        posix_kill(getmypid(), SIGKILL);
    }

    exit(1);
}

/**
 * Comprueba que ningún proceso terminó con un error de la base (interbloqueo 40P01, tope de espera de bloqueo
 * 55P03 u otro) y que cada falla es uno de los rechazos esperados.
 *
 * @param  array<int|string, array{ok: bool, valor: mixed, error: ?string, clase: ?string, sqlstate: ?string}>  $resultados
 * @param  array<int, string>  $rechazosEsperados  Fragmentos de los mensajes con que se puede rechazar una tarea
 */
function sinErroresDeLaBase(array $resultados, array $rechazosEsperados): void
{
    foreach ($resultados as $clave => $resultado) {
        expect($resultado['sqlstate'])->toBeNull("La tarea {$clave} terminó con un error de la base ({$resultado['sqlstate']}): {$resultado['error']}");

        if (! $resultado['ok']) {
            $esperado = collect($rechazosEsperados)->contains(fn (string $fragmento): bool => str_contains((string) $resultado['error'], $fragmento));

            expect($esperado)->toBeTrue("La tarea {$clave} falló de una forma inesperada ({$resultado['clase']}): {$resultado['error']}");
        }
    }
}

/**
 * Lo que devolvieron las tareas que terminaron bien.
 *
 * @param  array<int|string, array{ok: bool, valor: mixed}>  $resultados
 * @return Collection<int|string, mixed>
 */
function valoresExitosos(array $resultados): Collection
{
    return collect($resultados)->where('ok', true)->pluck('valor');
}

/**
 * Otra instancia pendiente del sorteo, con un premio de la cantidad dada.
 */
function instanciaConcurrente(Sorteo $sorteo, string $nombre, int $cantidad = 1): InstanciaSorteo
{
    $instancia = InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => $nombre,
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
    ]);
    PremioInstancia::create([
        'instancia_sorteo_id' => $instancia->id,
        'premio_id' => Premio::create(['nombre' => "Premio {$nombre}"])->id,
        'posicion' => 1,
        'cantidad' => $cantidad,
    ]);

    return $instancia;
}

/**
 * Sorteo de la instancia, como lo hace el controlador, después de esperar lo indicado. Devuelve el cartón ganador.
 */
function sortearEnElHijo(int $instanciaId, int $esperaEnMicrosegundos = 0): string
{
    usleep($esperaEnMicrosegundos);

    return app(ExecuteSorteoAction::class)->execute($instanciaId)['carton_number'];
}

/**
 * Carga de Poceada con el resumen por fecha que deja el procesamiento, para confirmarla o descartarla.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha
 */
function cargaConcurrente(Sorteo $sorteo, array $ticketsPorFecha, ImportStatus $estado): ImportLog
{
    $carga = cargaPoceada($sorteo, $ticketsPorFecha, $estado);
    $carga->update(['resumen' => ['por_fecha' => array_map('count', $ticketsPorFecha)], 'sha256' => hash('sha256', "carga {$carga->id}")]);

    return $carga->refresh();
}

/**
 * Tickets de 18 cifras desde el número dado.
 *
 * @return array<int, string>
 */
function ticketsConcurrentes(int $desde, int $cantidad): array
{
    return array_map(fn (int $numero): string => str_pad((string) $numero, 18, '0', STR_PAD_LEFT), range($desde, $desde + $cantidad - 1));
}

it('never gives more prizes than configured nor repeats a carton when 8 draws hit the same instance', function () {
    $caso = crearSorteo(cantidades: [3, 2], cartones: array_map('strval', range(1001, 1030)));
    CleanParticipantesAction::execute($caso->instancia->id);
    $instanciaId = $caso->instancia->id;

    $resultados = enProcesosSimultaneos(array_fill(0, 8, fn (): string => sortearEnElHijo($instanciaId)));

    sinErroresDeLaBase($resultados, ['ya ha finalizado', 'No hay más premios']);
    $ganadores = valoresExitosos($resultados);

    expect($ganadores)->toHaveCount(5)
        ->and($ganadores->unique())->toHaveCount(5)
        ->and(Ganador::count())->toBe(5)
        ->and(Ganador::distinct()->count('carton_number'))->toBe(5)
        ->and(SorteoAudit::count())->toBe(5)
        ->and(Ganador::where('premio_instancia_id', $caso->premios[0]->id)->count())->toBe(3)
        ->and(Ganador::where('premio_instancia_id', $caso->premios[1]->id)->count())->toBe(2)
        ->and(ParticipanteSorteo::whereIn('carton_number', $ganadores)->exists())->toBeFalse()
        ->and(ParticipanteSorteo::count())->toBe(25)
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Finalizada);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('concurrencia');

it('does not let a carton win in two instances of the same sorteo drawn at the same time', function () {
    $caso = crearSorteo(cartones: ['1001', '1002']);
    $instancias = collect([$caso->instancia]);

    foreach (range(2, 6) as $numero) {
        $instancias->push(instanciaConcurrente($caso->sorteo, "Instancia {$numero}"));
    }

    $instancias->each(fn (InstanciaSorteo $instancia) => CleanParticipantesAction::execute($instancia->id));

    $resultados = enProcesosSimultaneos($instancias->mapWithKeys(fn (InstanciaSorteo $instancia): array => [
        $instancia->id => fn (): string => sortearEnElHijo($instancia->id),
    ])->all());

    sinErroresDeLaBase($resultados, ['No hay participantes habilitados']);

    expect(valoresExitosos($resultados)->sort()->values()->all())->toBe(['1001', '1002'])
        ->and(Ganador::count())->toBe(2)
        ->and(Ganador::distinct()->count('carton_number'))->toBe(2)
        ->and(Ganador::distinct()->count('instancia_sorteo_id'))->toBe(2);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('concurrencia');

it('gives the turn to a single process and lets it be used only once', function () {
    $caso = crearSorteo(cantidades: [3], cartones: ['1001', '1002', '1003', '1004', '1005']);
    CleanParticipantesAction::execute($caso->instancia->id);
    $usuario = User::factory()->create();
    $instanciaId = $caso->instancia->id;

    $iniciar = function () use ($usuario, $instanciaId): array {
        $respuesta = $this->actingAs($usuario)->postJson(route('api.sorteo.iniciar'), ['instancia_sorteo_id' => $instanciaId]);

        return ['estado' => $respuesta->status(), 'turno' => $respuesta->json('turno')];
    };

    $inicios = enProcesosSimultaneos(array_fill(0, 6, $iniciar));

    sinErroresDeLaBase($inicios, []);
    $turno = collect($inicios)->pluck('valor')->firstWhere('estado', 200)['turno'] ?? null;

    expect(collect($inicios)->pluck('valor.estado')->countBy()->sortKeys()->all())->toBe([200 => 1, 409 => 5])
        ->and($turno)->toBeString();

    $realizar = function () use ($usuario, $instanciaId, $turno): array {
        $respuesta = $this->actingAs($usuario)->postJson(route('api.sorteo.realizar'), ['instancia_sorteo_id' => $instanciaId, 'turno' => $turno]);

        return ['estado' => $respuesta->status(), 'carton' => $respuesta->json('carton_number')];
    };

    $sorteos = enProcesosSimultaneos(array_fill(0, 6, $realizar));

    sinErroresDeLaBase($sorteos, []);

    expect(collect($sorteos)->pluck('valor.estado')->countBy()->sortKeys()->all())->toBe([200 => 1, 409 => 5])
        ->and(Ganador::count())->toBe(1)
        ->and(SorteoAudit::count())->toBe(1)
        ->and($caso->instancia->refresh()->estado)->toBe(InstanciaStatus::Pendiente);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('concurrencia');

it('draws while a Poceada file is confirmed or discarded without deadlocks', function (string $operacion) {
    // En cada ronda la confirmación o el descarte larga con más ventaja: los sorteos le llegan antes, durante o
    // después de que tome sus bloqueos, así se prueban los dos órdenes posibles.
    foreach ([0, 2_000, 5_000, 10_000] as $ronda => $ventajaEnMicrosegundos) {
        $sorteo = sorteoPoceada();
        $base = ($ronda + 1) * 1000;
        cargaConcurrente($sorteo, [
            '2026-12-21' => ticketsConcurrentes($base + 100, 30),
            '2026-12-22' => ticketsConcurrentes($base + 200, 30),
        ], ImportStatus::Completada);
        $confirmada = cargaConcurrente($sorteo, ['2026-12-23' => ticketsConcurrentes($base + 300, 10)], ImportStatus::Completada);
        $diaria21 = diariaPoceada($sorteo, '2026-12-21', [1, 1]);
        $diaria22 = diariaPoceada($sorteo, '2026-12-22');
        diariaPoceada($sorteo, '2026-12-23');
        diariaPoceada($sorteo, '2026-12-24');
        finalPoceada($sorteo);
        ArmarListaPoceada::pendientes($sorteo->id);

        $carga = $operacion === 'descartar una carga confirmada'
            ? $confirmada
            : cargaConcurrente($sorteo, ['2026-12-24' => ticketsConcurrentes($base + 400, 10)], ImportStatus::PorConfirmar);

        $resultados = enProcesosSimultaneos([
            'diaria 21, primer premio' => fn (): string => sortearEnElHijo($diaria21->id, $ventajaEnMicrosegundos),
            'diaria 21, segundo premio' => fn (): string => sortearEnElHijo($diaria21->id, $ventajaEnMicrosegundos),
            'diaria 22' => fn (): string => sortearEnElHijo($diaria22->id, $ventajaEnMicrosegundos),
            $operacion => fn (): bool => tap(true, fn () => $operacion === 'confirmar'
                ? ConfirmarImportacionPoceada::execute(ImportLog::findOrFail($carga->id))
                : DescartarImportacionPoceada::execute(ImportLog::findOrFail($carga->id))),
        ]);

        sinErroresDeLaBase($resultados, [
            ReglasDeModalidad::ARCHIVO_POCEADA_SIN_TERMINAR,
            ReglasDeModalidad::LISTA_POCEADA_DESACTUALIZADA,
            ...($operacion === 'descartar una carga confirmada' ? ['intervino en un sorteo ya realizado'] : []),
        ]);

        $operacionHecha = $resultados[$operacion]['ok'];
        $sorteosHechos = collect($resultados)->except($operacion)->where('ok', true)->count();
        $ganadores = Ganador::query()->whereHas('instanciaSorteo', fn ($query) => $query->where('sorteo_id', $sorteo->id))->get();
        $estadoEsperado = match (true) {
            $operacion === 'confirmar' => ImportStatus::Completada,
            $operacionHecha => ImportStatus::Descartada,
            default => ImportStatus::Completada,
        };

        expect($operacionHecha || $operacion === 'descartar una carga confirmada')->toBeTrue("Ronda {$ronda}: no se pudo {$operacion}: {$resultados[$operacion]['error']}")
            ->and($carga->refresh()->status)->toBe($estadoEsperado)
            ->and($ganadores)->toHaveCount($sorteosHechos)
            ->and($ganadores->every(fn (Ganador $ganador): bool => $ganador->ticketPoceada?->importLog?->status === ImportStatus::Completada))->toBeTrue()
            ->and($ganadores->groupBy('instancia_sorteo_id')->every(fn (Collection $porInstancia): bool => $porInstancia->pluck('carton_number')->unique()->count() === $porInstancia->count()))->toBeTrue()
            ->and(SorteoAudit::whereIn('instancia_sorteo_id', [$diaria21->id, $diaria22->id])->count())->toBe($sorteosHechos)
            ->and(TicketPoceada::where('import_log_id', $carga->id)->exists())->toBe($estadoEsperado === ImportStatus::Completada);
    }
})->with([
    'confirmar',
    'descartar una carga por confirmar',
    'descartar una carga confirmada',
])->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('concurrencia');
