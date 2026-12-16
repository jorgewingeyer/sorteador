<?php

use App\Actions\Sorteo\StoreSorteo;
use App\Actions\Sorteo\ToggleSorteoStatus;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

it('does not replace the active sorteo when creating a new one', function () {
    $primero = StoreSorteo::execute(['nombre' => 'Primero', 'instancias_por_sorteo' => 1]);
    $segundo = StoreSorteo::execute(['nombre' => 'Segundo', 'instancias_por_sorteo' => 1]);

    expect($primero->refresh()->is_active)->toBeTrue()
        ->and($segundo->refresh()->is_active)->toBeFalse();
});

it('shows the newest sorteo when old data has several active ones', function () {
    $viejo = Sorteo::create(['nombre' => 'Viejo', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    Sorteo::create(['nombre' => 'Nuevo', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    $viejo->update(['descripcion' => 'tocado después']);

    $this->actingAs(User::factory()->create())
        ->get(route('pantalla.en-vivo'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sorteoNombre', 'Nuevo'));
});

it('locks every sorteo before activating one, so two activations cannot overlap', function (Closure $activar) {
    Sorteo::create(['nombre' => 'Otro', 'instancias_por_sorteo' => 1, 'is_active' => false]);

    $consultas = [];
    DB::listen(function (QueryExecuted $query) use (&$consultas): void {
        $consultas[] = $query->sql;
    });

    $activar();

    $bloqueo = collect($consultas)->search(fn (string $sql) => str_contains($sql, 'select') && str_contains($sql, 'from "sorteos"') && str_contains($sql, 'order by "id" asc'));
    $activacion = collect($consultas)->search(fn (string $sql) => str_contains($sql, 'update "sorteos" set "is_active"'));

    expect($bloqueo)->toBeInt()
        ->and($activacion)->toBeInt()
        ->and($bloqueo)->toBeLessThan($activacion);

    if (DB::getDriverName() === 'pgsql') {
        expect($consultas[$bloqueo])->toContain('for update');
    }
})->with([
    'al activar' => [fn () => ToggleSorteoStatus::execute(Sorteo::firstOrFail(), true)],
    'al crear' => [fn () => StoreSorteo::execute(['nombre' => 'Nuevo'])],
]);

it('leaves only one active sorteo when old data has several', function () {
    $primero = Sorteo::create(['nombre' => 'A', 'instancias_por_sorteo' => 1, 'is_active' => true]);
    Sorteo::create(['nombre' => 'B', 'instancias_por_sorteo' => 1, 'is_active' => true]);

    ToggleSorteoStatus::execute($primero, true);

    expect(Sorteo::where('is_active', true)->pluck('nombre')->all())->toBe(['A']);
});

it('activates the first sorteo', function () {
    expect(StoreSorteo::execute(['nombre' => 'Primero'])->is_active)->toBeTrue();
});
