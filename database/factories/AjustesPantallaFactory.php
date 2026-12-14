<?php

namespace Database\Factories;

use App\Enums\DisenoPantalla;
use App\Models\AjustesPantalla;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AjustesPantalla>
 */
class AjustesPantallaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'diseno' => DisenoPantalla::Clasico,
            'sonido' => true,
        ];
    }
}
