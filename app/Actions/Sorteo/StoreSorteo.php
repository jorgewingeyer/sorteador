<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Events\SorteoCreated;
use App\Models\Sorteo;
use Illuminate\Support\Facades\DB;

class StoreSorteo extends Action
{
    /**
     * Crea el sorteo con sus instancias, todo o nada.
     *
     * El sorteo nace activo solo si no hay otro activo: crear uno no cambia el que se está mostrando.
     *
     * @param  array{nombre: string, descripcion?: string|null, diseno?: string|null, instancias?: array<int, array{nombre: string, fecha_ejecucion: string}>}  $data
     */
    public static function execute(array $data): Sorteo
    {
        $sorteo = DB::transaction(function () use ($data): Sorteo {
            $sorteo = Sorteo::create([
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'diseno' => $data['diseno'] ?? null,
                'instancias_por_sorteo' => 1,
                'is_active' => false,
            ]);

            foreach ($data['instancias'] ?? [] as $instancia) {
                StoreInstanciaSorteo::execute([
                    'sorteo_id' => $sorteo->id,
                    'nombre' => $instancia['nombre'],
                    'fecha_ejecucion' => $instancia['fecha_ejecucion'],
                ]);
            }

            return $sorteo;
        });

        ActivarSiNoHayOtro::execute($sorteo);
        $sorteo->refresh();

        event(new SorteoCreated($sorteo));

        return $sorteo;
    }
}
