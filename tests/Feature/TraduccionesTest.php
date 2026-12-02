<?php

use App\Models\User;
use Illuminate\Support\Arr;

beforeEach(fn () => app()->setLocale('es'));

it('translates every message of the framework', function (string $archivo) {
    $claves = fn (string $ruta): array => collect(Arr::dot(Arr::except(require $ruta, ['custom', 'attributes'])))->keys()->sort()->values()->all();

    expect($claves(lang_path("es/{$archivo}.php")))
        ->toBe($claves(base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$archivo}.php")));
})->with(['auth', 'pagination', 'passwords', 'validation']);

it('keeps the placeholders of every message', function (string $archivo) {
    $marcas = fn (string $ruta): array => collect(Arr::dot(Arr::except(require $ruta, ['custom', 'attributes'])))
        ->map(fn (string $texto): array => Arr::sort(array_unique(preg_match_all('/:[a-z]+/', $texto, $m) ? $m[0] : [])))
        ->map(fn (array $marcas): string => implode(' ', $marcas))
        ->sortKeys()
        ->all();

    $original = $marcas(base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$archivo}.php"));

    foreach ($marcas(lang_path("es/{$archivo}.php")) as $clave => $encontradas) {
        expect($encontradas)->toBe($original[$clave], "{$archivo}.{$clave}");
    }
})->with(['auth', 'passwords', 'validation']);

it('explains in Spanish that the credentials are wrong', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'mala'])
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
});

it('names the fields in Spanish', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('profile.update'), ['name' => '', 'email' => 'no-es-un-correo'])
        ->assertSessionHasErrors([
            'name' => 'El campo nombre es obligatorio.',
            'email' => 'El campo correo electrónico debe ser una dirección de correo válida.',
        ]);
});
