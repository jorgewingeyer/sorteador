<?php

namespace App\Http\Controllers;

use App\Actions\Sorteo\SorteoEnPantalla;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function index()
    {
        ['sorteo' => $sorteo, 'instancia' => $instancia] = SorteoEnPantalla::execute();

        return Inertia::render('welcome/welcome', [
            'instanciaSorteoId' => $instancia ? $instancia->id : null,
            'sorteoNombre' => $sorteo ? $sorteo->nombre : null,
            'instanciaNombre' => $instancia ? $instancia->nombre : null,
        ]);
    }
}
