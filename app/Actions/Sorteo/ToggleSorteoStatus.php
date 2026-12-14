<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class ToggleSorteoStatus extends Action
{
    /**
     * Mientras haya un sorteo en curso en el sorteo que se desactiva (el mismo, o el activo que deja de
     * serlo al activar otro) se rechaza: el sorteo anunciado fallaría por estar inactivo.
     *
     * @throws ValidationException Si se intenta activar un sorteo oculto o hay un sorteo en curso.
     */
    public static function execute(Sorteo $sorteo, bool $status): Sorteo
    {
        return DB::transaction(function () use ($sorteo, $status) {
            if ($status) {
                // Las activaciones se atienden de a una: solo puede quedar un sorteo activo
                Sorteo::query()->orderBy('id')->lockForUpdate()->pluck('id');

                ExigirSinSorteoEnCurso::execute(...Sorteo::query()
                    ->where('id', '!=', $sorteo->id)
                    ->where('is_active', true)
                    ->pluck('id')
                    ->all());

                Sorteo::where('id', '!=', $sorteo->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            if (! $status) {
                Sorteo::query()->lockForUpdate()->findOrFail($sorteo->id);

                ExigirSinSorteoEnCurso::execute($sorteo->id);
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
