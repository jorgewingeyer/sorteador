<?php

namespace App\Actions\Pantalla;

use App\Actions\Action;
use App\Models\AjustesPantalla;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

abstract class GuardarAjustesPantalla extends Action
{
    /**
     * Guarda el diseño general y el sonido de la pantalla, y registra quién los cambió.
     *
     * @param  array{diseno: string, sonido: bool}  $data
     */
    public static function execute(array $data): AjustesPantalla
    {
        $ajustes = AjustesPantalla::query()->firstOrNew();
        $antes = self::resumen(AjustesPantalla::actuales());

        $ajustes->fill(['diseno' => $data['diseno'], 'sonido' => (bool) $data['sonido']])->save();

        Log::info('Ajustes de la pantalla modificados', [
            'user_id' => Auth::id(),
            'antes' => $antes,
            'despues' => self::resumen($ajustes),
        ]);

        return $ajustes;
    }

    /**
     * @return array{diseno: string, sonido: bool}
     */
    private static function resumen(AjustesPantalla $ajustes): array
    {
        return ['diseno' => $ajustes->diseno->value, 'sonido' => $ajustes->sonido];
    }
}
