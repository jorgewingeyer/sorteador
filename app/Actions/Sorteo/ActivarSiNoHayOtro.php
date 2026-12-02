<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;

abstract class ActivarSiNoHayOtro extends Action
{
    /**
     * Activa un sorteo recién creado solo si no hay otro activo.
     *
     * Se ejecuta con el sorteo ya guardado: si se crean dos a la vez, el segundo ve al primero.
     */
    public static function execute(Sorteo $sorteo): void
    {
        DB::transaction(function () use ($sorteo): void {
            Sorteo::query()->orderBy('id')->lockForUpdate()->pluck('id');

            if (Sorteo::where('is_active', true)->doesntExist()) {
                Sorteo::whereKey($sorteo->id)->update(['is_active' => true]);
            }
        });
    }
}
