<?php

namespace Database\Factories;

use App\Models\Agencia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Agencia>
 */
class AgenciaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agencia' => fake()->unique()->numberBetween(1, 999),
            'subagencia' => fake()->numberBetween(0, 93),
            'zona' => fake()->numberBetween(1, 9),
            'localidad' => fake()->randomElement(['RESISTENCIA', 'FONTANA', 'VILLA ANGELA', 'CHARATA', 'QUITILIPI']),
            'estado' => 'Activo',
            'sincronizada_en' => now(),
        ];
    }
}
