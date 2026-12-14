<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * El usuario de prueba, con contraseña conocida, se crea solo en desarrollo y en las pruebas.
     * En los demás entornos los operadores se crean con `php artisan operadores:crear`.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('No se crea el usuario de prueba fuera de desarrollo. Usa php artisan operadores:crear.');

            return;
        }

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'password',
                'email_verified_at' => now(),
            ]
        );
    }
}
