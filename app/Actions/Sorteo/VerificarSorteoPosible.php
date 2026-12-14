<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use Exception;

/**
 * Revisión previa, para no mostrar una cuenta regresiva que no puede terminar en un sorteo.
 * La validación que decide es la de ExecuteSorteoAction, con la instancia bloqueada.
 */
abstract class VerificarSorteoPosible extends Action
{
    /**
     * @throws Exception Con el motivo, si la instancia no se puede sortear ahora.
     */
    public static function execute(InstanciaSorteo $instancia): void
    {
        if ($instancia->estado === InstanciaStatus::Finalizada) {
            throw new Exception('Esta instancia de sorteo ya ha finalizado.');
        }

        if (! $instancia->sorteo->is_active) {
            throw new Exception('El sorteo no está activo.');
        }

        if ($instancia->fecha_ejecucion->isAfter(now()->endOfDay())) {
            throw new Exception("La instancia está programada para el {$instancia->fecha_ejecucion->format('d/m/Y')}. No se puede sortear antes de ese día.");
        }

        $origen = ReglasDeModalidad::verificarOrigen($instancia, $instancia->sorteo);

        $habilitados = $instancia->participantesSorteo()
            ->whereNotIn('carton_number', ReglasDeModalidad::cartonesExcluidos($instancia, $instancia->sorteo));

        if ($habilitados->doesntExist()) {
            throw new Exception('No hay participantes habilitados para este sorteo. Ejecute la limpieza primero.');
        }

        ReglasDeModalidad::verificarVigencia($instancia, $instancia->sorteo, $origen);

        $cartonesPorPremio = $instancia->ganadores()
            ->get(['premio_instancia_id', 'carton_number'])
            ->groupBy('premio_instancia_id')
            ->map(fn ($ganadores): int => $ganadores->unique('carton_number')->count());

        $quedanPremios = $instancia->premiosInstancia()->get()->contains(
            fn (PremioInstancia $premio): bool => $cartonesPorPremio->get($premio->id, 0) < ($premio->cantidad ?? 1)
        );

        if (! $quedanPremios) {
            throw new Exception('No hay más premios configurados para sortear.');
        }
    }
}
