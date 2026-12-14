<?php

namespace App\Http\Controllers;

use App\Actions\Pantalla\CifrasDelCarton;
use App\Actions\Pantalla\DisenoEnPantalla;
use App\Actions\Sorteo\SorteoEnPantalla;
use App\Models\AjustesPantalla;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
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
}
