<?php

namespace App\Http\Controllers;

use App\Actions\Sorteo\DetalleSorteo;
use App\Actions\Sorteo\ExecuteSorteoAction;
use App\Actions\Sorteo\GetAllSorteos;
use App\Actions\Sorteo\ResetearGanadores;
use App\Actions\Sorteo\SorteoEnVivo;
use App\Actions\Sorteo\StoreSorteo;
use App\Actions\Sorteo\ToggleSorteoStatus;
use App\Actions\Sorteo\ToggleSorteoVisibility;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Actions\Sorteo\UpdateSorteo;
use App\Actions\Sorteo\VerificarSorteoPosible;
use App\Http\Requests\Participantes\ImportRequest;
use App\Http\Requests\Poceada\ImportarArchivoRequest;
use App\Http\Requests\Sorteo\IniciarSorteoRequest;
use App\Http\Requests\Sorteo\RealizarSorteoRequest;
use App\Http\Requests\Sorteo\ResetearGanadoresRequest;
use App\Http\Requests\Sorteo\StoreRequest;
use App\Http\Requests\Sorteo\ToggleStatusRequest;
use App\Http\Requests\Sorteo\ToggleVisibilityRequest;
use App\Http\Requests\Sorteo\UpdateRequest;
use App\Http\Resources\SorteoResource;
use App\Models\InstanciaSorteo;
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

        return Inertia::render('sorteo/sorteo', [
            'listSorteos' => $response->getData(true),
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
            'ocultos' => $request->boolean('ocultos'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('sorteo/nuevo');
    }

    public function show(Sorteo $sorteo): Response
    {
        return Inertia::render('sorteo/detalle', [
            'sorteo' => (new SorteoResource($sorteo))->resolve(),
            'otroActivo' => Sorteo::where('is_active', true)->whereKeyNot($sorteo->id)->latest('id')->value('nombre'),
            ...DetalleSorteo::execute($sorteo),
            'maxUploadKb' => ImportRequest::maxUploadKb(),
            'maxUploadKbPoceada' => ImportarArchivoRequest::maxUploadKb(),
        ]);
    }

    public function update(UpdateRequest $request, Sorteo $sorteo): RedirectResponse
    {
        UpdateSorteo::execute($sorteo, $request->validated());

        return back()->with('status', 'Sorteo actualizado.');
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

        return redirect()->route('sorteo.show', $sorteo)->with('status', 'Sorteo creado correctamente');
    }

    /**
     * Toma el turno para sortear una instancia y anuncia el inicio a las pantallas.
     */
    public function iniciar(IniciarSorteoRequest $request): JsonResponse
    {
        $instancia = InstanciaSorteo::findOrFail($request->integer('instancia_sorteo_id'));

        try {
            VerificarSorteoPosible::execute($instancia);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        $turno = TurnoDeSorteo::tomar($instancia);

        if ($turno === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hay un sorteo en curso. Espere a que se muestre el resultado.',
            ], 409);
        }

        SorteoEnVivo::iniciar($instancia, $turno);

        return response()->json([
            'status' => 'ok',
            'turno' => $turno,
            'id' => SorteoEnVivo::id($turno),
            'segundos' => TurnoDeSorteo::SEGUNDOS,
        ]);
    }

    /**
     * Realiza un sorteo aleatorio para una instancia específica.
     */
    public function realizar(RealizarSorteoRequest $request): JsonResponse
    {
        $instancia = InstanciaSorteo::findOrFail($request->integer('instancia_sorteo_id'));
        $turno = $request->validated('turno');

        if (! TurnoDeSorteo::usar($instancia, $turno)) {
            return response()->json([
                'status' => 'error',
                'message' => 'El turno venció o ya se usó. Vuelva a iniciar el sorteo.',
            ], 409);
        }

        try {
            $resultado = app(ExecuteSorteoAction::class)->execute($instancia->id);
        } catch (\Exception $e) {
            TurnoDeSorteo::liberar($instancia, $turno);
            SorteoEnVivo::cancelar($instancia, $turno);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }

        SorteoEnVivo::mostrar($instancia, $turno, $resultado);

        return response()->json([...$resultado, ...SorteoEnVivo::datosDeModalidad($instancia, $resultado)]);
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

    /**
     * Oculta un sorteo de los listados o lo vuelve a mostrar.
     */
    public function toggleVisibility(ToggleVisibilityRequest $request, Sorteo $sorteo): JsonResponse
    {
        return (new SorteoResource(ToggleSorteoVisibility::execute($sorteo, $request->boolean('is_hidden'))))
            ->additional(['status' => 'ok'])
            ->response();
    }
}
