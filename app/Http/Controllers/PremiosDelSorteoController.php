<?php

namespace App\Http\Controllers;

use App\Actions\Sorteo\GuardarPremios;
use App\Enums\InstanciaStatus;
use App\Http\Requests\Sorteo\GuardarPremiosRequest;
use App\Http\Resources\SorteoResource;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PremiosDelSorteoController extends Controller
{
    public function edit(Request $request, Sorteo $sorteo): Response
    {
        $instancias = $sorteo->instancias()
            ->with(['premiosInstancia' => fn ($query) => $query->orderBy('posicion'), 'premiosInstancia.premio'])
            ->withExists('ganadores')
            ->orderBy('fecha_ejecucion')
            ->orderBy('id')
            ->get();

        return Inertia::render('sorteo/premios', [
            'sorteo' => (new SorteoResource($sorteo))->resolve(),
            'instancias' => $instancias->map(fn (InstanciaSorteo $instancia): array => [
                'id' => $instancia->id,
                'nombre' => $instancia->nombre,
                'editable' => $instancia->estado === InstanciaStatus::Pendiente && ! $instancia->ganadores_exists,
                'premios' => $instancia->premiosInstancia->map(fn (PremioInstancia $asignado): array => [
                    'premio_id' => $asignado->premio_id,
                    'nombre' => $asignado->premio->nombre,
                    'cantidad' => $asignado->cantidad,
                ])->all(),
            ]),
            'catalogo' => Premio::orderBy('nombre')->get(['id', 'nombre']),
            'instanciaId' => $request->integer('instancia') ?: null,
        ]);
    }

    public function update(GuardarPremiosRequest $request, Sorteo $sorteo): RedirectResponse
    {
        $data = $request->validated();

        GuardarPremios::execute($sorteo, $data['instancias'], $data['premios']);

        return redirect()->route('sorteo.show', $sorteo)->with('status', 'Premios guardados.');
    }
}
