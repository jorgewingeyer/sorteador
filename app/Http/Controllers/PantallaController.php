<?php

namespace App\Http\Controllers;

use App\Actions\Pantalla\DisenoEnPantalla;
use App\Actions\Sorteo\SorteoEnPantalla;
use App\Actions\Sorteo\SorteoEnVivo;
use App\Models\AjustesPantalla;
use Illuminate\Http\JsonResponse;

class PantallaController extends Controller
{
    /**
     * Estado que consultan las pantallas para seguir el sorteo en vivo.
     */
    public function estado(): JsonResponse
    {
        ['sorteo' => $sorteo, 'instancia' => $instancia] = SorteoEnPantalla::execute();

        return response()->json([
            'sorteo' => $sorteo ? [...$sorteo->only(['id', 'nombre']), 'modalidad' => $sorteo->modalidad->value] : null,
            'instancia' => $instancia?->only(['id', 'nombre']),
            'en_vivo' => $sorteo ? SorteoEnVivo::estado($sorteo->id) : null,
            'pantalla' => [
                'diseno' => DisenoEnPantalla::execute($sorteo)->value,
                'sonido' => AjustesPantalla::actuales()->sonido,
            ],
        ]);
    }
}
