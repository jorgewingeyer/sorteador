<?php

namespace App\Http\Controllers;

use App\Actions\Pantalla\CifrasDelCarton;
use App\Actions\Pantalla\DisenoEnPantalla;
use App\Actions\Sorteo\SorteoEnPantalla;
use App\Actions\Sorteo\SorteoEnVivo;
use App\Models\AjustesPantalla;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class PantallaController extends Controller
{
    /**
     * Pantalla del sorteo, la que se transmite. Muestra el sorteo activo y sigue los sorteos que se realizan desde el panel.
     */
    public function show(): Response
    {
        ['sorteo' => $sorteo, 'instancia' => $instancia] = SorteoEnPantalla::execute();

        return Inertia::render('welcome/welcome', [
            'instanciaSorteoId' => $instancia ? $instancia->id : null,
            'sorteoNombre' => $sorteo ? $sorteo->nombre : null,
            'instanciaNombre' => $instancia ? $instancia->nombre : null,
            'diseno' => DisenoEnPantalla::execute($sorteo)->value,
            'sonido' => AjustesPantalla::actuales()->sonido,
            'modalidad' => $sorteo?->modalidad->value ?? 'padron',
            'cifras' => CifrasDelCarton::execute($sorteo, $instancia),
        ]);
    }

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
