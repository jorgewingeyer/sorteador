<?php

namespace App\Http\Controllers;

use App\Actions\EntregaPremio\GenerateDeliveryReceiptAction;
use App\Actions\Sorteo\RegisterEntregaPremioAction;
use App\Http\Requests\EntregaPremio\StoreRequest;
use App\Models\EntregaPremio;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use PDOException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EntregaPremioController extends Controller
{
    public const ERROR_DEL_SISTEMA = 'No se pudo registrar la entrega por un error del sistema. Vuelve a intentarlo y, si se repite, avisa al administrador.';

    /**
     * Registra la entrega. Los rechazos del negocio se muestran tal cual; un error de la base de datos
     * se informa en el registro de la aplicación y el operador ve un texto fijo, sin detalles internos.
     */
    public function store(StoreRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        try {
            $foto = $request->file('foto_evidencia');

            RegisterEntregaPremioAction::execute(
                (int) $data['ganador_id'],
                $data,
                $foto
            );

            if ($request->expectsJson()) {
                return response()->json(['status' => 'ok', 'message' => 'Entrega registrada correctamente.']);
            }

            return back()->with('status', 'Entrega registrada correctamente.');
        } catch (QueryException|PDOException $e) {
            report($e);

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => self::ERROR_DEL_SISTEMA], 500);
            }

            return back()->withErrors(['error' => self::ERROR_DEL_SISTEMA]);
        } catch (\Exception $e) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function downloadReceipt(EntregaPremio $entrega): Response
    {
        return GenerateDeliveryReceiptAction::execute($entrega);
    }

    /**
     * Muestra la foto de evidencia, que está en el disco privado. Las que quedaron en el disco
     * público se pasan con `php artisan entregas:mover-evidencias`.
     */
    public function evidencia(EntregaPremio $entrega): StreamedResponse
    {
        $path = $entrega->foto_evidencia_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
