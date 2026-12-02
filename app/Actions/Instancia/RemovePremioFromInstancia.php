<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class RemovePremioFromInstancia extends Action
{
    public static function execute(InstanciaSorteo $instancia, int $premioId, int $posicion): void
    {
        DB::transaction(function () use ($instancia, $premioId, $posicion) {
            EnsureInstanciaEditable::execute($instancia);

            $premio = PremioInstancia::where('instancia_sorteo_id', $instancia->id)
                ->where('premio_id', $premioId)
                ->where('posicion', $posicion)
                ->first();

            if ($premio?->ganadores()->exists()) {
                throw ValidationException::withMessages([
                    'posicion' => ['Ese premio ya fue sorteado: quitarlo borraría a su ganador.'],
                ]);
            }

            $premio?->delete();
        });
    }
}
