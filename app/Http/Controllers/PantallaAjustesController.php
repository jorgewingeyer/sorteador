<?php

namespace App\Http\Controllers;

use App\Actions\Pantalla\DisenoEnPantalla;
use App\Actions\Pantalla\GuardarAjustesPantalla;
use App\Actions\Sorteo\SorteoEnPantalla;
use App\Enums\DisenoPantalla;
use App\Http\Requests\Pantalla\UpdateAjustesRequest;
use App\Models\AjustesPantalla;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PantallaAjustesController extends Controller
{
    public function edit(): Response
    {
        $ajustes = AjustesPantalla::actuales();
        ['sorteo' => $sorteo] = SorteoEnPantalla::execute();

        return Inertia::render('pantalla/ajustes', [
            'ajustes' => ['diseno' => $ajustes->diseno->value, 'sonido' => $ajustes->sonido],
            'enPantalla' => [
                'sorteo' => $sorteo?->nombre,
                'diseno' => DisenoEnPantalla::execute($sorteo)->value,
                'origen' => $sorteo?->diseno ? 'sorteo' : 'general',
            ],
        ]);
    }

    /**
     * Muestra un diseño con un sorteo de muestra. No toca la pantalla al aire ni los sorteos.
     */
    public function vistaPrevia(DisenoPantalla $diseno): Response
    {
        return Inertia::render('welcome/vista-previa', [
            'diseno' => $diseno->value,
            'sonido' => AjustesPantalla::actuales()->sonido,
        ]);
    }

    public function update(UpdateAjustesRequest $request): RedirectResponse
    {
        GuardarAjustesPantalla::execute($request->validated());

        return back()->with('status', 'Ajustes guardados.');
    }
}
