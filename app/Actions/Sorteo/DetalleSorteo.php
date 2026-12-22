<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Agencias\SincronizarAgencias;
use App\Actions\Instancia\EliminarDiaria;
use App\Actions\Instancia\SiguientePaso;
use App\Actions\Poceada\ResumenImportacionPoceada;
use App\Actions\Sistema\EstadoDeLaCola;
use App\Enums\InstanciaStatus;
use App\Http\Resources\InstanciaSorteoResource;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Support\Collection;

abstract class DetalleSorteo extends Action
{
    /**
     * Padrón e instancias del sorteo, con lo que le falta a cada una.
     *
     * @return array{padron: array<string, mixed>|null, archivos: list<array<string, mixed>>|null, agencias: array{cantidad: int, actualizadas_en: string|null}|null, instancias: array<int, array<string, mixed>>, cola: array{pendientes: int, mas_antiguo_desde: ?string, demorada: bool, fallidos_ultimas_24h: int}}
     */
    public static function execute(Sorteo $sorteo): array
    {
        $instancias = $sorteo->instancias()
            ->with([
                'premiosInstancia' => fn ($query) => $query->orderBy('posicion'),
                'premiosInstancia.premio',
                'ganadores.entregaPremio',
            ])
            ->withCount('participantesSorteo')
            ->withExists('auditorias')
            ->orderBy('fecha_ejecucion')
            ->orderBy('id')
            ->get();

        $esPoceada = $sorteo->esPoceada();

        return [
            'padron' => $esPoceada ? null : self::padron($sorteo->ultimoImport),
            'archivos' => $esPoceada ? ResumenImportacionPoceada::execute($sorteo) : null,
            'agencias' => $esPoceada ? SincronizarAgencias::estado() : null,
            'instancias' => $instancias->map(fn (InstanciaSorteo $instancia): array => self::instancia($instancia, $sorteo))->all(),
            'cola' => EstadoDeLaCola::execute(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function padron(?ImportLog $import): ?array
    {
        if ($import === null) {
            return null;
        }

        return [
            'id' => $import->id,
            'file_name' => $import->file_name,
            'status' => $import->status->value,
            'total_rows' => $import->total_rows,
            'processed_rows' => $import->imported_rows + $import->skipped_rows,
            'created_at' => $import->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function instancia(InstanciaSorteo $instancia, Sorteo $sorteo): array
    {
        // Un cartón compartido gasta un solo premio: se cuentan premios sorteados, no personas.
        $sorteados = $instancia->ganadores->groupBy(fn (Ganador $ganador): string => "{$ganador->premio_instancia_id}|{$ganador->carton_number}");

        return [
            ...(new InstanciaSorteoResource($instancia))->resolve(),
            'premios' => $instancia->premiosInstancia->map(fn (PremioInstancia $asignado): array => [
                'posicion' => $asignado->posicion,
                'nombre' => $asignado->premio->nombre,
                'cantidad' => $asignado->cantidad,
            ])->all(),
            'paso' => SiguientePaso::execute($instancia, $sorteo, $sorteo->ultimoImport)->value,
            'participantes' => $instancia->participantes_sorteo_count,
            // Solo se prepara sola la lista de las instancias que no empezaron
            'lista_al_dia' => $instancia->estado === InstanciaStatus::Finalizada
                || $instancia->ganadores->isNotEmpty()
                || ($sorteo->esPoceada()
                    ? $instancia->tieneListaPoceadaArmada()
                    : $instancia->import_log_id === $sorteo->ultimoImport?->id),
            'ganadores' => $sorteados->count(),
            'entregas_pendientes' => $sorteados
                ->filter(fn (Collection $titulares): bool => $titulares->every(fn (Ganador $ganador): bool => $ganador->entregaPremio === null))
                ->count(),
            'se_puede_eliminar' => EliminarDiaria::motivo($instancia, $sorteo, $instancia->ganadores->isNotEmpty(), (bool) $instancia->auditorias_exists) === null,
        ];
    }
}
