<?php

namespace App\Http\Controllers;

use App\Actions\Premios\CreatePremio;
use App\Actions\Premios\GetAllPremios;
use App\Http\Requests\Premio\StoreRequest;
use App\Http\Resources\Premios\PremioResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PremioController extends Controller
{
    public function index(Request $request): Response
    {
        $premios = GetAllPremios::execute(['page' => (int) $request->query('page', 1)]);
        $premios->load('instancias.instanciaSorteo.sorteo');

        return Inertia::render('premios/premios', [
            'premios' => PremioResource::collection($premios),
        ]);
    }

    public function store(StoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        CreatePremio::execute($data);

        return redirect()->route('premios')->with('success', 'Premio creado correctamente.');
    }
}
