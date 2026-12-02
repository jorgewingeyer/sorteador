<?php

namespace App\Http\Controllers;

use App\Actions\Premios\GetAllPremios;
use App\Actions\Sorteo\ExecuteSorteoAction;
use App\Actions\Sorteo\GetAllSorteos;
use App\Actions\Sorteo\ResetearGanadores;
use App\Actions\Sorteo\StoreSorteo;
use App\Actions\Sorteo\ToggleSorteoStatus;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Http\Requests\Sorteo\IniciarSorteoRequest;
use App\Http\Requests\Sorteo\RealizarSorteoRequest;
use App\Http\Requests\Sorteo\ResetearGanadoresRequest;
use App\Http\Requests\Sorteo\StoreRequest;
use App\Http\Requests\Sorteo\ToggleStatusRequest;
use App\Http\Resources\Premios\PremioResource;
use App\Http\Resources\SorteoResource;
use App\Models\Sorteo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SorteoController extends Controller
{
    public function index(Request $request): Response
    {
        $response = GetAllSorteos::execute([
            'page' => 1,
            'per_page' => (int) $request->query('per_page', 10),
            'sort' => 'created_at',
            'direction' => 'desc',
        ]);
        $premios = GetAllPremios::execute([
            'page' => 1,
            'per_page' => 100,
            'sort' => 'nombre',
            'direction' => 'asc',
        ]);

        return Inertia::render('sorteo/sorteo', [
            'listSorteos' => $response->getData(true),
            'premios' => PremioResource::collection($premios)->response()->getData(true),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        return GetAllSorteos::execute([
            'page' => (int) $request->query('page', 1),
            'per_page' => (int) $request->query('per_page', 15),
            'sort' => (string) $request->query('sort', 'created_at'),
            'direction' => (string) $request->query('direction', 'desc'),
            'nombre' => (string) $request->query('nombre', ''),
        ]);
    }

    public function show(Sorteo $sorteo): JsonResponse
    {
        return (new SorteoResource($sorteo->load('instancias')))
            ->additional(['status' => 'ok'])
            ->response();
    }

    public function store(StoreRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $sorteo = StoreSorteo::execute($data);

        if ($request->expectsJson()) {
            return (new SorteoResource($sorteo))
                ->additional(['status' => 'ok'])
                ->response();
        }

        return redirect()->route('sorteo')
            ->with('status', 'Sorteo creado correctamente')
            ->with('created_sorteo_id', $sorteo->id);
    }

    /**
     * Toma el turno para sortear una instancia, antes de la cuenta regresiva.
     */
    public function iniciar(IniciarSorteoRequest $request): JsonResponse
    {
        $turno = TurnoDeSorteo::tomar($request->integer('instancia_sorteo_id'));

        if ($turno === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hay un sorteo en curso. Espere a que se muestre el resultado.',
            ], 409);
        }

        return response()->json([
            'status' => 'ok',
            'turno' => $turno,
            'segundos' => TurnoDeSorteo::SEGUNDOS,
        ]);
    }

    /**
     * Realiza un sorteo aleatorio para una instancia específica.
     */
    public function realizar(RealizarSorteoRequest $request): JsonResponse
    {
        $instanciaId = $request->integer('instancia_sorteo_id');
        $turno = $request->validated('turno');

        if (! TurnoDeSorteo::usar($instanciaId, $turno)) {
            return response()->json([
                'status' => 'error',
                'message' => 'El turno venció o ya se usó. Vuelva a iniciar el sorteo.',
            ], 409);
        }

        try {
            return response()->json(app(ExecuteSorteoAction::class)->execute($instanciaId));
        } catch (\Exception $e) {
            TurnoDeSorteo::liberar($instanciaId, $turno);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resetea los ganadores de un sorteo específico o de todos (solo para administradores).
     */
    public function resetearGanadores(ResetearGanadoresRequest $request): JsonResponse
    {
        try {
            return response()->json(ResetearGanadores::execute($request->validated('sorteo_id')));
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function toggleStatus(ToggleStatusRequest $request, Sorteo $sorteo): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        try {
            ToggleSorteoStatus::execute($sorteo, (bool) $data['is_active']);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['error' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return (new SorteoResource($sorteo->fresh()))
                ->additional(['status' => 'ok', 'message' => 'Estado actualizado'])
                ->response();
        }

        return back()->with('status', 'Estado actualizado');
    }
}
