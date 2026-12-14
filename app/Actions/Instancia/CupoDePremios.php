<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use Illuminate\Support\Facades\DB;

/**
 * Cuántos cartones ganó cada premio de la instancia y si queda alguno por sortear. Cuenta cartones
 * distintos, no personas (un cartón compartido gasta un solo premio), igual que ExecuteSorteoAction.
 */
abstract class CupoDePremios extends Action
{
    /**
     * Cartones distintos que ganó cada premio asignado, por id de PremioInstancia.
     *
     * @return array<int, int>
     */
    public static function cartonesPorPremio(InstanciaSorteo $instancia): array
    {
        return Ganador::query()
            ->where('instancia_sorteo_id', $instancia->id)
            ->select('premio_instancia_id', DB::raw('count(distinct carton_number) as total'))
            ->groupBy('premio_instancia_id')
            ->pluck('total', 'premio_instancia_id')
            ->map(fn (int|string $total): int => (int) $total)
            ->all();
    }

    /**
     * Si a algún premio asignado de la instancia le quedan unidades por sortear.
     */
    public static function quedanPremios(InstanciaSorteo $instancia): bool
    {
        $cartonesPorPremio = self::cartonesPorPremio($instancia);

        return PremioInstancia::query()
            ->where('instancia_sorteo_id', $instancia->id)
            ->get(['id', 'cantidad'])
            ->contains(fn (PremioInstancia $premio): bool => ($cartonesPorPremio[$premio->id] ?? 0) < ($premio->cantidad ?? 1));
    }
}
