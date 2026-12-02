<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Events\SorteoCreated;
use App\Models\Sorteo;

class StoreSorteo extends Action
{
    /**
     * El sorteo nace activo solo si no hay otro activo: crear uno no cambia el que se está mostrando.
     *
     * @param  array{nombre: string, descripcion?: string|null, instancias_por_sorteo: int}  $data
     */
    public static function execute(array $data): Sorteo
    {
        $sorteo = Sorteo::create([
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'instancias_por_sorteo' => $data['instancias_por_sorteo'],
            'is_active' => Sorteo::where('is_active', true)->doesntExist(),
        ]);

        event(new SorteoCreated($sorteo));

        return $sorteo;
    }
}
