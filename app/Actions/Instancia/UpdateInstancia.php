<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

abstract class UpdateInstancia extends Action
{
    /**
     * Corrige el nombre y la fecha de una instancia que no finalizó.
     *
     * @param  array{nombre: string, fecha_ejecucion: string}  $data
     */
    public static function execute(InstanciaSorteo $instancia, array $data): void
    {
        DB::transaction(function () use ($instancia, $data): void {
            EnsureInstanciaEditable::execute($instancia);

            $antes = self::resumen($instancia);

            $instancia->update([
                'nombre' => $data['nombre'],
                'fecha_ejecucion' => Carbon::parse($data['fecha_ejecucion']),
            ]);

            // La fecha habilita el sorteo: queda registro de quién la cambió.
            Log::info("Instancia {$instancia->id} modificada", [
                'user_id' => Auth::id(),
                'antes' => $antes,
                'despues' => self::resumen($instancia),
            ]);
        });
    }

    /**
     * @return array{nombre: string, fecha_ejecucion: string}
     */
    private static function resumen(InstanciaSorteo $instancia): array
    {
        return [
            'nombre' => $instancia->nombre,
            'fecha_ejecucion' => $instancia->fecha_ejecucion->format('d/m/Y H:i'),
        ];
    }
}
