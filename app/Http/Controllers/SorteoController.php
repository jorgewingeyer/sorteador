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
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PDOException;

class SorteoController extends Controller
{
    /** Lo que ve el operador (y la pantalla) ante una falla de la base de datos: el detalle queda reportado. */
    public const FALLA_DEL_SERVIDOR = 'No se pudo completar la operación por una falla del servidor. No se registró ningún resultado; vuelve a intentarlo y, si se repite, avisa al administrador.';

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
        } catch (QueryException|PDOException $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => self::FALLA_DEL_SERVIDOR], 500);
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
     *
     * Si el sorteo no se realiza, libera el turno y avisa a las pantallas. Un rechazo esperado (las reglas
     * del sorteo) responde 422 con su motivo; una falla de la base de datos, 500 con un texto fijo, sin
     * detalles técnicos, y queda reportada.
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
        } catch (QueryException|PDOException $e) {
            report($e);
            TurnoDeSorteo::liberar($instancia, $turno);
            SorteoEnVivo::cancelar($instancia, $turno);

            return response()->json([
                'status' => 'error',
                'message' => self::FALLA_DEL_SERVIDOR,
            ], 500);
        } catch (\Exception $e) {
            TurnoDeSorteo::liberar($instancia, $turno);
            SorteoEnVivo::cancelar($instancia, $turno);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        SorteoEnVivo::mostrar($instancia, $turno, $resultado);
        TurnoDeSorteo::terminar($instancia, $turno);

        return response()->json([...$resultado, ...SorteoEnVivo::datosDeModalidad($instancia, $resultado)]);
    }

    /**
     * Resetea los ganadores de un sorteo, con la confirmación escrita y el motivo que valida el pedido.
     * Queda registrado en la base quién lo hizo y qué ganadores y auditorías afectó.
     */
    public function resetearGanadores(ResetearGanadoresRequest $request): JsonResponse
    {
        try {
            return response()->json(ResetearGanadores::execute($request->integer('sorteo_id'), (string) $request->validated('motivo')));
        } catch (ValidationException $e) {
            throw $e;
        } catch (QueryException|PDOException $e) {
            report($e);

            return response()->json(['error' => self::FALLA_DEL_SERVIDOR], 500);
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
            $mensaje = $e instanceof QueryException || $e instanceof PDOException ? self::FALLA_DEL_SERVIDOR : $e->getMessage();

            if ($mensaje === self::FALLA_DEL_SERVIDOR) {
                report($e);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $mensaje,
                ], 422);
            }

            return back()->withErrors(['error' => $mensaje]);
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
