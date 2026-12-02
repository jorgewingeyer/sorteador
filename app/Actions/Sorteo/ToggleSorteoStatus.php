<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class ToggleSorteoStatus extends Action
{
    /**
     * @throws ValidationException Si se intenta activar un sorteo oculto.
     */
    public static function execute(Sorteo $sorteo, bool $status): Sorteo
    {
        return DB::transaction(function () use ($sorteo, $status) {
            if ($status) {
                // Las activaciones se atienden de a una: solo puede quedar un sorteo activo
                Sorteo::query()->orderBy('id')->lockForUpdate()->pluck('id');

                Sorteo::where('id', '!=', $sorteo->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            $actualizados = Sorteo::query()
                ->whereKey($sorteo->id)
                ->when($status, fn ($query) => $query->whereNull('hidden_at'))
                ->update(['is_active' => $status]);

            if ($actualizados === 0) {
                throw ValidationException::withMessages([
                    'error' => ['El sorteo está oculto. Vuelva a mostrarlo antes de activarlo.'],
                ]);
            }

            return $sorteo->refresh();
        });
    }
}
