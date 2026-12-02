<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

abstract class UpdateSorteo extends Action
{
    /**
     * Corrige el nombre y la descripción de un sorteo.
     *
     * @param  array{nombre: string, descripcion?: string|null}  $data
     */
    public static function execute(Sorteo $sorteo, array $data): void
    {
        $antes = $sorteo->only(['nombre', 'descripcion']);

        $sorteo->update(['nombre' => $data['nombre'], 'descripcion' => $data['descripcion'] ?? null]);

        Log::info("Sorteo {$sorteo->id} modificado", [
            'user_id' => Auth::id(),
            'antes' => $antes,
            'despues' => $sorteo->only(['nombre', 'descripcion']),
        ]);
    }
}
