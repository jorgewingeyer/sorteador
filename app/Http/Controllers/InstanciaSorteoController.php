<?php

namespace App\Http\Controllers;

use App\Actions\Instancia\AddPremioToInstancia;
use App\Actions\Instancia\AvanceDePremios;
use App\Actions\Instancia\CerrarInstancia;
use App\Actions\Instancia\EliminarDiaria;
use App\Actions\Instancia\RemovePremioFromInstancia;
use App\Actions\Instancia\SiguientePaso;
use App\Actions\Instancia\UpdateInstancia;
use App\Actions\Premios\GetAllPremios;
use App\Actions\Sorteo\DatosDelSorteo;
use App\Actions\Sorteo\ReglasDeModalidad;
use App\Actions\Sorteo\StoreInstanciaSorteo;
use App\Http\Requests\Instancia\AddPremioRequest;
use App\Http\Requests\Instancia\CerrarInstanciaRequest;
use App\Http\Requests\Instancia\RemovePremioRequest;
use App\Http\Requests\Instancia\SaveRequest;
use App\Http\Resources\InstanciaSorteoResource;
use App\Http\Resources\Premios\PremioResource;
use App\Http\Resources\SorteoResource;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PDOException;
use Throwable;

class InstanciaSorteoController extends Controller
{
    private const FALLA_DEL_SERVIDOR = 'No se pudo completar la operación por una falla del servidor. Vuelve a intentarlo y, si se repite, avisa al administrador.';

    public function show(InstanciaSorteo $instancia): Response
    {
        $instancia->load([
            'sorteo.ultimoImport',
            'ganadores' => fn ($query) => $query->orderByDesc('id'),
            'ganadores.premioInstancia.premio',
            'ganadores.inscripto',
            'ganadores.ticketPoceada.importLog:id,file_name,created_at',
            'ganadores.entregaPremio',
        ]);

        $datosDelSorteo = DatosDelSorteo::execute($instancia);
        $instancia->ganadores->each(fn (Ganador $ganador) => $ganador->setAttribute('datos_del_sorteo', $datosDelSorteo[$ganador->carton_number] ?? null));

        // Count participants ready for raffle
        $participantsCount = $instancia->participantesSorteo()->count();
        $sePuedeCerrar = CerrarInstancia::motivo($instancia, $instancia->sorteo) === null;

        // Get all available prizes for the dropdown
        $premios = GetAllPremios::execute([
            'page' => 1,
            'per_page' => 100,
            'sort' => 'nombre',
            'direction' => 'asc',
        ]);

        return Inertia::render('sorteo/instancia', [
            'instancia' => (new InstanciaSorteoResource($instancia))->resolve(),
            'sorteo' => (new SorteoResource($instancia->sorteo))->resolve(),
            'participantsCount' => $participantsCount,
            'avance' => AvanceDePremios::execute($instancia),
            'paso' => SiguientePaso::execute($instancia, $instancia->sorteo, $instancia->sorteo->ultimoImport)->value,
            'ganadores' => $instancia->ganadores, // TODO: Use resource
            'premios' => PremioResource::collection($premios)->resolve(),
            'sePuedeCerrar' => $sePuedeCerrar,
        ]);
    }

    public function addPremio(AddPremioRequest $request, InstanciaSorteo $instancia): RedirectResponse
    {
        $data = $request->validated();

        try {
            AddPremioToInstancia::execute($instancia, (int) $data['premio_id'], (int) $data['posicion'], (int) ($data['cantidad'] ?? 1));

            return redirect()->back()->with('status', 'Premio asignado a la instancia correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => $this->mensajeDeError($e)]);
        }
    }

    public function removePremio(RemovePremioRequest $request, InstanciaSorteo $instancia): RedirectResponse
    {
        $data = $request->validated();

        try {
            $finalizada = RemovePremioFromInstancia::execute($instancia, (int) $data['premio_id'], (int) $data['posicion']);

            return redirect()->back()->with('status', $finalizada
                ? 'Premio quitado. La instancia no tenía más premios por sortear y quedó finalizada.'
                : 'Premio eliminado de la instancia.');
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => $this->mensajeDeError($e)]);
        }
    }

    public function store(SaveRequest $request, Sorteo $sorteo): RedirectResponse
    {
        $validated = $request->validated();

        StoreInstanciaSorteo::execute([
            'sorteo_id' => $sorteo->id,
            'nombre' => $validated['nombre'],
            'fecha_ejecucion' => $validated['fecha_ejecucion'],
            'tipo' => $validated['tipo'] ?? null,
            'fecha_venta' => $validated['fecha_venta'] ?? null,
        ]);

        return redirect()->back()->with('status', 'Instancia creada correctamente.');
    }

    public function update(SaveRequest $request, InstanciaSorteo $instancia): RedirectResponse
    {
        UpdateInstancia::execute($instancia, $request->validated());

        return redirect()->back()->with('status', 'Instancia actualizada correctamente.');
    }

    /**
     * Elimina una diaria de Poceada pendiente y sin ganadores, y vuelve al detalle del sorteo.
     */
    public function destroy(InstanciaSorteo $instancia): RedirectResponse
    {
        $sorteoId = $instancia->sorteo_id;

        EliminarDiaria::execute($instancia);

        return to_route('sorteo.show', $sorteoId)->with('status', 'Diaria eliminada correctamente.');
    }

    public function clean(InstanciaSorteo $instancia): RedirectResponse
    {
        try {
            $result = ReglasDeModalidad::armarLista($instancia);

            return redirect()->back()->with('status', $result['message']);
        } catch (\Exception $e) {
            $prefijo = $instancia->sorteo->esPoceada() ? 'No se pudo preparar la lista: ' : 'Error al limpiar participantes: ';

            return redirect()->back()->withErrors(['error' => $prefijo.$this->mensajeDeError($e)]);
        }
    }

    /**
     * Finaliza a mano una instancia que ya no puede seguir sorteando, con el motivo, que queda registrado.
     */
    public function cerrar(CerrarInstanciaRequest $request, InstanciaSorteo $instancia): RedirectResponse
    {
        CerrarInstancia::execute($instancia, (string) $request->validated('motivo'));

        return redirect()->back()->with('status', 'Instancia cerrada. Los premios sin sortear quedaron sin ganador.');
    }

    /**
     * El motivo de un rechazo se muestra tal cual; una falla de la base de datos, con un texto fijo y reportada.
     */
    private function mensajeDeError(Throwable $e): string
    {
        if ($e instanceof QueryException || $e instanceof PDOException) {
            report($e);

            return self::FALLA_DEL_SERVIDOR;
        }

        return $e instanceof ValidationException ? collect($e->errors())->flatten()->first() ?? $e->getMessage() : $e->getMessage();
    }
}
