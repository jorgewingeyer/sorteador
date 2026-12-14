<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\PasoInstancia;
use App\Enums\TipoInstancia;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;

abstract class SiguientePaso extends Action
{
    /**
     * Qué falta para sortear la instancia. Es informativo: la validación que decide es la de ExecuteSorteoAction.
     *
     * Si vienen cargados, usa los premios y la cantidad de participantes de la instancia y las instancias
     * del sorteo, para no consultar una vez por instancia al listar todas.
     */
    public static function execute(InstanciaSorteo $instancia, Sorteo $sorteo, ?ImportLog $ultimoImport): PasoInstancia
    {
        return match ($sorteo->modalidad) {
            ModalidadSorteo::Padron => self::padron($instancia, $sorteo, $ultimoImport),
            ModalidadSorteo::Poceada => self::poceada($instancia, $sorteo, $ultimoImport),
        };
    }

    private static function padron(InstanciaSorteo $instancia, Sorteo $sorteo, ?ImportLog $ultimoImport): PasoInstancia
    {
        return match (true) {
            $instancia->estado === InstanciaStatus::Finalizada => PasoInstancia::Finalizada,
            $ultimoImport === null => PasoInstancia::SinPadron,
            $ultimoImport->status === ImportStatus::Procesando => PasoInstancia::PadronProcesando,
            $ultimoImport->status === ImportStatus::Fallida => PasoInstancia::PadronIncompleto,
            ! self::tienePremios($instancia) => PasoInstancia::SinPremios,
            self::tieneGanadores($instancia) && ! self::tieneParticipantes($instancia) && $instancia->import_log_id === $ultimoImport->id => PasoInstancia::PorCerrar,
            ! self::tieneParticipantes($instancia) => PasoInstancia::SinLista,
            $instancia->import_log_id !== $ultimoImport->id => PasoInstancia::ListaVieja,
            ! $sorteo->is_active => PasoInstancia::SorteoInactivo,
            $instancia->fecha_ejecucion->isAfter(now()->endOfDay()) => PasoInstancia::Programada,
            default => PasoInstancia::Lista,
        };
    }

    /**
     * Basta con el último archivo: mientras uno está en proceso o por confirmar no se puede subir otro
     * (ImportarArchivoPoceada), así que si hay uno sin terminar es el último.
     */
    private static function poceada(InstanciaSorteo $instancia, Sorteo $sorteo, ?ImportLog $ultimoImport): PasoInstancia
    {
        return match (true) {
            $instancia->estado === InstanciaStatus::Finalizada => PasoInstancia::Finalizada,
            $ultimoImport?->status === ImportStatus::Procesando => PasoInstancia::PadronProcesando,
            $ultimoImport?->status === ImportStatus::PorConfirmar => PasoInstancia::ArchivoPorConfirmar,
            ! self::tienePremios($instancia) => PasoInstancia::SinPremios,
            $instancia->esFinal() && self::hayDiariasPendientes($sorteo) => PasoInstancia::DiariasPendientes,
            self::tieneGanadores($instancia) && ! self::tieneParticipantes($instancia) => PasoInstancia::PorCerrar,
            ! $instancia->tieneListaPoceadaArmada() => PasoInstancia::SinLista,
            ! self::tieneParticipantes($instancia) => PasoInstancia::SinTickets,
            ! $sorteo->is_active => PasoInstancia::SorteoInactivo,
            $instancia->fecha_ejecucion->isAfter(now()->endOfDay()) => PasoInstancia::Programada,
            default => PasoInstancia::Lista,
        };
    }

    private static function tienePremios(InstanciaSorteo $instancia): bool
    {
        if ($instancia->relationLoaded('premiosInstancia')) {
            return $instancia->premiosInstancia->isNotEmpty();
        }

        return (bool) ($instancia->premios_instancia_exists ?? $instancia->premiosInstancia()->exists());
    }

    /**
     * Con ganadores y sin nadie más en la lista, la instancia ya no puede sortear: se cierra a mano
     * (CerrarInstancia).
     */
    private static function tieneGanadores(InstanciaSorteo $instancia): bool
    {
        if ($instancia->relationLoaded('ganadores')) {
            return $instancia->ganadores->isNotEmpty();
        }

        return (bool) ($instancia->ganadores_exists ?? $instancia->ganadores()->exists());
    }

    private static function tieneParticipantes(InstanciaSorteo $instancia): bool
    {
        if (isset($instancia->participantes_sorteo_count)) {
            return $instancia->participantes_sorteo_count > 0;
        }

        return (bool) ($instancia->participantes_sorteo_exists ?? $instancia->participantesSorteo()->exists());
    }

    private static function hayDiariasPendientes(Sorteo $sorteo): bool
    {
        if ($sorteo->relationLoaded('instancias')) {
            return $sorteo->instancias->contains(
                fn (InstanciaSorteo $instancia): bool => $instancia->tipo === TipoInstancia::Diaria && $instancia->estado === InstanciaStatus::Pendiente
            );
        }

        return $sorteo->instancias()
            ->where('tipo', TipoInstancia::Diaria)
            ->where('estado', InstanciaStatus::Pendiente)
            ->exists();
    }
}
