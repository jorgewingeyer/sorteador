<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\RegistroAccion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class RemovePremioFromInstancia extends Action
{
    /**
     * Quita un premio que todavía no se sorteó. Si la instancia ya tiene ganadores y, sin ese premio, no le
     * queda ninguno por sortear, la instancia finaliza: si no, quedaría pendiente para siempre (solo un
     * sorteo la finaliza) y, en Poceada, la final la esperaría. Al finalizar, el evento del modelo arma las
     * listas que la esperaban (la de la final, si era la última diaria) y queda registrado quién lo hizo.
     *
     * @return bool Si la instancia quedó finalizada
     *
     * @throws ValidationException Si el premio ya se sorteó, la instancia finalizó o hay un sorteo en curso.
     */
    public static function execute(InstanciaSorteo $instancia, int $premioId, int $posicion): bool
    {
        return DB::transaction(function () use ($instancia, $premioId, $posicion): bool {
            EnsureInstanciaEditable::execute($instancia);

            $premio = PremioInstancia::with('premio')
                ->where('instancia_sorteo_id', $instancia->id)
                ->where('premio_id', $premioId)
                ->where('posicion', $posicion)
                ->first();

            if ($premio?->ganadores()->exists()) {
                throw ValidationException::withMessages([
                    'posicion' => ['Ese premio ya fue sorteado: quitarlo borraría a su ganador.'],
                ]);
            }

            if ($premio === null) {
                return false;
            }

            $premio->delete();

            $actual = InstanciaSorteo::query()->findOrFail($instancia->id);

            if (! $actual->ganadores()->exists() || CupoDePremios::quedanPremios($actual)) {
                return false;
            }

            $actual->update(['estado' => InstanciaStatus::Finalizada]);

            RegistroAccion::create([
                'tipo' => RegistroAccion::PREMIO_QUITADO,
                'user_id' => Auth::id(),
                'sorteo_id' => $actual->sorteo_id,
                'instancia_sorteo_id' => $actual->id,
                'detalle' => [
                    'premio_id' => $premio->premio_id,
                    'premio' => $premio->premio?->nombre,
                    'posicion' => $premio->posicion,
                    'cantidad' => $premio->cantidad,
                    'instancia_finalizada' => true,
                ],
            ]);

            Log::info("Instancia {$actual->id} finalizada al quitar su último premio pendiente", [
                'user_id' => Auth::id(),
                'premio_id' => $premio->premio_id,
                'posicion' => $premio->posicion,
            ]);

            return true;
        });
    }
}
