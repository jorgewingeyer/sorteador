<?php

use App\Actions\Sistema\EstadoDeLaCola;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trabajo en la tabla de la cola, disponible desde hace los segundos dados.
 */
function trabajoEnCola(int $disponibleHaceSegundos, ?int $tomadoHaceSegundos = null): void
{
    $ahora = now()->getTimestamp();

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => $tomadoHaceSegundos === null ? 0 : 1,
        'reserved_at' => $tomadoHaceSegundos === null ? null : $ahora - $tomadoHaceSegundos,
        'available_at' => $ahora - $disponibleHaceSegundos,
        'created_at' => $ahora - $disponibleHaceSegundos,
    ]);
}

function trabajoFallido(Carbon $fallo): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'Error',
        'failed_at' => $fallo,
    ]);
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-21 22:00:00');
    config(['queue.default' => 'database']);
});

it('returns zeros when the queue is not stored in the database', function () {
    config(['queue.default' => 'sync']);
    trabajoEnCola(600);
    trabajoFallido(now());

    expect(EstadoDeLaCola::execute())->toBe(['pendientes' => 0, 'mas_antiguo_desde' => null, 'demorada' => false, 'fallidos_ultimas_24h' => 0]);
});

it('reports an empty queue', function () {
    expect(EstadoDeLaCola::execute())->toBe(['pendientes' => 0, 'mas_antiguo_desde' => null, 'demorada' => false, 'fallidos_ultimas_24h' => 0]);
});

it('reports the oldest available job and a delay past three minutes', function (int $segundos, bool $demorada) {
    trabajoEnCola($segundos);
    trabajoEnCola(10);
    trabajoEnCola(-60);

    $estado = EstadoDeLaCola::execute();

    expect($estado['pendientes'])->toBe(3)
        ->and($estado['mas_antiguo_desde'])->toBe(now()->subSeconds($segundos)->toIso8601String())
        ->and($estado['demorada'])->toBe($demorada);
})->with([
    'dos minutos' => [120, false],
    'tres minutos justos' => [180, false],
    'más de tres minutos' => [181, true],
]);

it('does not count a job in progress as waiting until it can be retried', function () {
    trabajoEnCola(600, tomadoHaceSegundos: 30);

    expect(EstadoDeLaCola::execute())->toMatchArray(['pendientes' => 1, 'mas_antiguo_desde' => null, 'demorada' => false]);

    config(['queue.connections.database.retry_after' => 20]);

    expect(EstadoDeLaCola::execute())->toMatchArray(['pendientes' => 1, 'demorada' => true]);
});

it('does not report a delay while the worker is processing other jobs', function () {
    trabajoEnCola(600, tomadoHaceSegundos: 2);
    trabajoEnCola(600);
    trabajoEnCola(600);

    expect(EstadoDeLaCola::execute())->toMatchArray([
        'pendientes' => 3,
        'mas_antiguo_desde' => now()->subMinutes(10)->toIso8601String(),
        'demorada' => false,
    ]);
});

it('does not report a delay while a long job is in progress', function () {
    trabajoEnCola(900, tomadoHaceSegundos: 500);
    trabajoEnCola(900);

    expect(EstadoDeLaCola::execute()['demorada'])->toBeFalse();
});

it('does not report a delay between two jobs when the worker took or finished one in the last three minutes', function (int $segundos, bool $demorada) {
    trabajoEnCola(600);
    Cache::put(EstadoDeLaCola::CLAVE_DE_ACTIVIDAD, now()->getTimestamp() - $segundos);

    expect(EstadoDeLaCola::execute()['demorada'])->toBe($demorada);
})->with([
    'hace un segundo' => [1, false],
    'hace tres minutos justos' => [180, false],
    'hace más de tres minutos' => [181, true],
]);

it('records the activity of the worker when it processes a job', function () {
    dispatch(fn () => null);

    expect(Cache::get(EstadoDeLaCola::CLAVE_DE_ACTIVIDAD))->toBeNull();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Cache::get(EstadoDeLaCola::CLAVE_DE_ACTIVIDAD))->toBe(now()->getTimestamp());
});

it('counts the jobs that failed in the last 24 hours', function () {
    trabajoFallido(now()->subHours(2));
    trabajoFallido(now()->subHours(23));
    trabajoFallido(now()->subHours(25));

    expect(EstadoDeLaCola::execute()['fallidos_ultimas_24h'])->toBe(2);
});
