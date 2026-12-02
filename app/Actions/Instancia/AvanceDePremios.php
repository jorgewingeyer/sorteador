<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\PremioInstancia;

abstract class AvanceDePremios extends Action
{
    /**
     * Cuánto se sorteó de cada premio, cuál se sortea ahora y cuál sigue.
     *
     * Es informativo: usa el mismo orden que ExecuteSorteoAction (de la posición más alta a la más baja)
     * y cuenta cartones, no personas.
     *
     * @return array{
     *     premios: array<int, array{premio_id: int, posicion: int, nombre: string, descripcion: string|null, cantidad: int, sorteados: int}>,
     *     actual: array{posicion: int, nombre: string, quedan: int, cantidad: int}|null,
     *     siguiente: array{posicion: int, nombre: string}|null,
     *     sorteados: int,
     *     total: int
     * }
     */
    public static function execute(InstanciaSorteo $instancia): array
    {
        $sorteadosPorPremio = $instancia->ganadores()
            ->get(['premio_instancia_id', 'carton_number'])
            ->groupBy('premio_instancia_id')
            ->map(fn ($ganadores): int => $ganadores->unique(fn (Ganador $ganador): string => $ganador->carton_number)->count());

        $premios = $instancia->premiosInstancia()->with('premio')->orderBy('posicion')->get()
            ->map(fn (PremioInstancia $asignado): array => [
                'premio_id' => $asignado->premio_id,
                'posicion' => $asignado->posicion,
                'nombre' => $asignado->premio->nombre,
                'descripcion' => $asignado->premio->descripcion,
                'cantidad' => $asignado->cantidad ?? 1,
                'sorteados' => $sorteadosPorPremio->get($asignado->id, 0),
            ]);

        $pendientes = $premios->filter(fn (array $premio): bool => $premio['sorteados'] < $premio['cantidad'])->sortByDesc('posicion')->values();
        $actual = $pendientes->get(0);
        $siguiente = $pendientes->get(1);

        return [
            'premios' => $premios->all(),
            'actual' => $actual === null ? null : [
                'posicion' => $actual['posicion'],
                'nombre' => $actual['nombre'],
                'quedan' => $actual['cantidad'] - $actual['sorteados'],
                'cantidad' => $actual['cantidad'],
            ],
            'siguiente' => $siguiente === null ? null : [
                'posicion' => $siguiente['posicion'],
                'nombre' => $siguiente['nombre'],
            ],
            'sorteados' => $premios->sum('sorteados'),
            'total' => $premios->sum('cantidad'),
        ];
    }
}
