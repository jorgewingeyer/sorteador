<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

abstract class UpdateSorteo extends Action
{
    /**
     * Corrige el nombre, la descripción y el diseño de pantalla de un sorteo.
     * Si no se envía el diseño, se conserva el que tenía.
     *
     * @param  array{nombre: string, descripcion?: string|null, diseno?: string|null}  $data
     */
    public static function execute(Sorteo $sorteo, array $data): void
    {
        $antes = self::resumen($sorteo);

        $sorteo->update([
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'diseno' => array_key_exists('diseno', $data) ? $data['diseno'] : $sorteo->diseno,
        ]);

        Log::info("Sorteo {$sorteo->id} modificado", [
            'user_id' => Auth::id(),
            'antes' => $antes,
            'despues' => self::resumen($sorteo),
        ]);
    }

    /**
     * @return array{nombre: string, descripcion: string|null, diseno: string|null}
     */
    private static function resumen(Sorteo $sorteo): array
    {
        return [...$sorteo->only(['nombre', 'descripcion']), 'diseno' => $sorteo->diseno?->value];
    }
}
