<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Enums\InstanciaStatus;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Carbon\Carbon;

class StoreInstanciaSorteo extends Action
{
    /**
     * Agrega una instancia al sorteo y prepara su lista, si ya hay un padrón.
     *
     * @param  array{sorteo_id: int, nombre: string, fecha_ejecucion: string}  $data
     */
    public static function execute(array $data): InstanciaSorteo
    {
        $sorteo = Sorteo::findOrFail($data['sorteo_id']);

        $instancia = $sorteo->instancias()->create([
            'nombre' => $data['nombre'],
            'fecha_ejecucion' => Carbon::parse($data['fecha_ejecucion']),
            'estado' => InstanciaStatus::Pendiente,
        ]);

        $sorteo->update([
            'instancias_por_sorteo' => max($sorteo->instancias_por_sorteo, $sorteo->instancias()->count()),
        ]);

        PrepararListasDeSorteo::dispatch($sorteo->id)->afterCommit();

        return $instancia;
    }
}
