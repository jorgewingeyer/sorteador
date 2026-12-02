<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Instancia\SiguientePaso;
use App\Enums\InstanciaStatus;
use App\Enums\PasoInstancia;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;

abstract class ResumenSorteo extends Action
{
    /**
     * El paso más urgente de las instancias pendientes y cuántas están en él.
     *
     * @return array{paso: PasoInstancia|null, cantidad: int, proxima: string|null, ganadores: int}
     */
    public static function execute(Sorteo $sorteo): array
    {
        $instancias = $sorteo->instancias;
        $pendientes = $instancias->where('estado', InstanciaStatus::Pendiente);

        $pasos = ($pendientes->isEmpty() ? $instancias : $pendientes)
            ->map(fn (InstanciaSorteo $instancia): PasoInstancia => SiguientePaso::execute($instancia, $sorteo, $sorteo->ultimoImport));

        $urgente = collect(PasoInstancia::cases())->first(fn (PasoInstancia $paso): bool => $pasos->contains($paso));

        return [
            'paso' => $urgente,
            'cantidad' => $pasos->filter(fn (PasoInstancia $paso): bool => $paso === $urgente)->count(),
            'proxima' => $pendientes->min('fecha_ejecucion')?->format('Y-m-d\TH:i'),
            'ganadores' => (int) ($sorteo->ganadores_count ?? $sorteo->ganadores()->count()),
        ];
    }
}
