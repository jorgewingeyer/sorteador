<?php

namespace App\Http\Controllers;

use App\Actions\EntregaPremio\GenerateDeliveryReceiptAction;
use App\Actions\Sorteo\RegisterEntregaPremioAction;
use App\Http\Requests\EntregaPremio\StoreRequest;
use App\Models\EntregaPremio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EntregaPremioController extends Controller
{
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
     * Muestra la foto de evidencia. Las anteriores al disco privado siguen en el público.
     */
    public function evidencia(EntregaPremio $entrega): StreamedResponse
    {
        $path = $entrega->foto_evidencia_path;

        foreach (['local', 'public'] as $disk) {
            if ($path && Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }

        abort(404);
    }
}
