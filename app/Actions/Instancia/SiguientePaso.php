<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\PasoInstancia;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;

abstract class SiguientePaso extends Action
{
    /**
     * Qué falta para sortear la instancia. Es informativo: la validación que decide es la de ExecuteSorteoAction.
     */
    public static function execute(InstanciaSorteo $instancia, Sorteo $sorteo, ?ImportLog $ultimoImport): PasoInstancia
    {
        $tienePremios = fn (): bool => (bool) ($instancia->premios_instancia_exists ?? $instancia->premiosInstancia()->exists());
        $tieneLista = fn (): bool => (bool) ($instancia->participantes_sorteo_exists ?? $instancia->participantesSorteo()->exists());

        return match (true) {
            $instancia->estado === InstanciaStatus::Finalizada => PasoInstancia::Finalizada,
            $ultimoImport === null => PasoInstancia::SinPadron,
            $ultimoImport->status === ImportStatus::Procesando => PasoInstancia::PadronProcesando,
            $ultimoImport->status === ImportStatus::Fallida => PasoInstancia::PadronIncompleto,
            ! $tienePremios() => PasoInstancia::SinPremios,
            ! $tieneLista() => PasoInstancia::SinLista,
            $instancia->import_log_id !== $ultimoImport->id => PasoInstancia::ListaVieja,
            ! $sorteo->is_active => PasoInstancia::SorteoInactivo,
            $instancia->fecha_ejecucion->isAfter(now()->endOfDay()) => PasoInstancia::Programada,
            default => PasoInstancia::Lista,
        };
    }
}
