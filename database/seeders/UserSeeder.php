<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Solo en desarrollo y en las pruebas: la fábrica deja la contraseña "password".
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('No se crea el usuario de prueba fuera de desarrollo. Usa php artisan operadores:crear.');

            return;
        }

        User::factory()->create([
            'name' => 'Test Test',
            'email' => 'test@example.com',
        ]);
    }
}
