<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class ToggleSorteoVisibility extends Action
{
    /**
     * Oculta un sorteo de los listados, o lo vuelve a mostrar. No borra ningún dato.
     *
     * La condición va en el mismo update: no se puede ocultar un sorteo que otro usuario
     * está activando en ese momento.
     *
     * @throws ValidationException Si el sorteo está activo.
     */
    public static function execute(Sorteo $sorteo, bool $hidden): Sorteo
    {
        $actualizados = Sorteo::query()
            ->whereKey($sorteo->id)
            ->when($hidden, fn ($query) => $query->where('is_active', false))
            ->update(['hidden_at' => $hidden ? now() : null]);

        if ($actualizados === 0) {
            throw ValidationException::withMessages([
                'error' => ['El sorteo está activo. Desactívelo antes de ocultarlo.'],
            ]);
        }

        Log::info("Sorteo {$sorteo->id} ".($hidden ? 'oculto' : 'visible'), ['user_id' => Auth::id()]);

        return $sorteo->refresh();
    }
}
