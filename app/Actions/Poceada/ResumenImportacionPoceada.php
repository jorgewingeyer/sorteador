<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Models\ImportLog;
use App\Models\Sorteo;

/**
 * ResumenImportacionPoceada
 *
 * Arma, para el panel, el desglose de cada carga de Poceada del sorteo: contadores, errores, qué
 * pasa con cada fecha de venta frente a las diarias y si se puede confirmar o descartar.
 */
abstract class ResumenImportacionPoceada extends Action
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function execute(Sorteo $sorteo): array
    {
        $diarias = $sorteo->instancias()
            ->where('tipo', TipoInstancia::Diaria)
            ->withCount('ganadores')
            ->orderBy('id')
            ->get()
            ->unique(fn ($diaria): string => $diaria->fecha_venta->format('Y-m-d'))
            ->keyBy(fn ($diaria): string => $diaria->fecha_venta->format('Y-m-d'));

        $fechasConGanadores = $diarias->filter(fn ($diaria): bool => $diaria->ganadores_count > 0)->keys()->all();
        $finalConGanadores = ConfirmarImportacionPoceada::finalConGanadores($sorteo->id);

        $importaciones = $sorteo->importaciones()->with('user')->orderByDesc('id')->get();

        return $importaciones->map(function (ImportLog $import) use ($diarias, $fechasConGanadores, $finalConGanadores): array {
            $resumen = $import->resumen ?? [];
            $porFecha = $resumen['por_fecha'] ?? [];
            ksort($porFecha);

            $fechas = [];
            foreach ($porFecha as $fecha => $tickets) {
                $diaria = $diarias->get($fecha);

                $fechas[] = [
                    'fecha' => $fecha,
                    'tickets' => (int) $tickets,
                    'aviso' => match (true) {
                        $diaria === null => 'sin_diaria',
                        $diaria->estado === InstanciaStatus::Pendiente && $diaria->ganadores_count === 0 => 'diaria_pendiente',
                        default => 'diaria_sorteada',
                    },
                    'instancia' => $diaria?->nombre,
                ];
            }

            $motivoNoConfirmar = ConfirmarImportacionPoceada::motivo($import, $finalConGanadores);
            $motivoNoDescartar = DescartarImportacionPoceada::motivo($import, $fechasConGanadores, $finalConGanadores);

            return [
                'id' => $import->id,
                'file_name' => $import->file_name,
                'sha256' => $import->sha256,
                'status' => $import->status->value,
                'created_at' => $import->created_at->toISOString(),
                'usuario' => $import->user?->name,
                'total_rows' => $import->total_rows,
                'procesadas' => $import->imported_rows + $import->skipped_rows,
                'resumen' => $resumen,
                'errores' => $import->error_log ?? [],
                'fechas' => $fechas,
                'puede_confirmar' => $motivoNoConfirmar === null,
                'motivo_no_confirmar' => $motivoNoConfirmar,
                'puede_descartar' => $motivoNoDescartar === null,
                'motivo_no_descartar' => $motivoNoDescartar,
            ];
        })->all();
    }
}
