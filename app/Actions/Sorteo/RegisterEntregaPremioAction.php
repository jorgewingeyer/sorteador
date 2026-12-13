<?php

namespace App\Actions\Sorteo;

use App\Models\EntregaPremio;
use App\Models\Ganador;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RegisterEntregaPremioAction
{
    /**
     * Registra la entrega de un premio a un ganador específico.
     *
     * Un cartón gasta un solo premio: si lo comparten varios titulares, se entrega a uno solo.
     *
     * @param  int  $ganadorId  ID del registro en la tabla 'ganadores'
     * @param  array<string, mixed>  $data  Datos de entrega (dni_receptor, nombre_receptor, observaciones)
     *
     * @throws Exception
     */
    public static function execute(int $ganadorId, array $data, ?UploadedFile $fotoEvidencia = null): EntregaPremio
    {
        $ganador = Ganador::findOrFail($ganadorId);

        // Subir foto si existe (disco privado: contiene datos personales)
        $fotoPath = null;
        if ($fotoEvidencia) {
            $path = $fotoEvidencia->store('evidencia_entregas', 'local');
            if (! $path) {
                throw new Exception('Error al guardar la foto de evidencia.');
            }
            $fotoPath = $path;
        }

        try {
            return DB::transaction(function () use ($ganador, $data, $fotoPath): EntregaPremio {
                $entregado = Ganador::with('entregaPremio')
                    ->where('premio_instancia_id', $ganador->premio_instancia_id)
                    ->where('carton_number', $ganador->carton_number)
                    ->lockForUpdate()
                    ->get()
                    ->first(fn (Ganador $titular): bool => $titular->entregaPremio !== null);

                if ($entregado?->is($ganador)) {
                    throw new Exception('El premio para este ganador ya ha sido entregado.');
                }

                if ($entregado) {
                    throw new Exception('El premio de este cartón ya fue entregado a otro titular.');
                }

                return EntregaPremio::create([
                    'ganador_id' => $ganador->id,
                    'fecha_entrega' => now(),
                    'dni_receptor' => $data['dni_receptor'] ?? $ganador->inscripto?->dni,
                    'nombre_receptor' => $data['nombre_receptor'] ?? $ganador->inscripto?->full_name,
                    'observaciones' => $data['observaciones'] ?? null,
                    'foto_evidencia_path' => $fotoPath,
                ]);
            });
        } catch (Throwable $e) {
            // Si falla, borrar la foto subida para no dejar basura
            if ($fotoPath) {
                Storage::disk('local')->delete($fotoPath);
            }
            throw $e;
        }
    }
}
