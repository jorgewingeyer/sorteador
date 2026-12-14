<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;

it('creates the test user with a known password only in development and testing', function (string $seeder, string $entorno, bool $loCrea) {
    app()->detectEnvironment(fn (): string => $entorno);

    app($seeder)->run();

    expect(User::query()->where('email', 'test@example.com')->exists())->toBe($loCrea);
})->with([
    DatabaseSeeder::class,
    UserSeeder::class,
])->with([
    'local' => ['local', true],
    'testing' => ['testing', true],
    'production' => ['production', false],
    'staging' => ['staging', false],
]);
