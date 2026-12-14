<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Instancia\VerificarTipoYFechaDeVenta;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StoreInstanciaSorteo extends Action
{
    /**
     * Agrega una instancia al sorteo y prepara su lista, si ya hay un padrón.
     *
     * En Poceada, una diaria nueva suma su fecha de venta a la promoción: la lista de la final queda
     * desactualizada y se vuelve a armar cuando no quedan diarias pendientes. Para eso, al agregar una diaria
     * bloquea primero las instancias pendientes y después el sorteo (orden común: instancias, sorteo, carga).
     * El bloqueo se decide por el tipo pedido, antes de leer el sorteo: en padrón el tipo no llega y, si
     * llegara, se ignora (bloquear de más no cambia el resultado).
     *
     * @param  array{sorteo_id: int, nombre: string, fecha_ejecucion: string, tipo?: string|null, fecha_venta?: string|null}  $data
     */
    public static function execute(array $data): InstanciaSorteo
    {
        $instancia = DB::transaction(function () use ($data): InstanciaSorteo {
            if (TipoInstancia::tryFrom($data['tipo'] ?? '') === TipoInstancia::Diaria) {
                ConfirmarImportacionPoceada::bloquearInstanciasPendientes($data['sorteo_id']);
            }

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($data['sorteo_id']);

            ExigirSinSorteoEnCurso::execute($sorteo->id);

            $tipo = $sorteo->esPoceada() ? TipoInstancia::tryFrom($data['tipo'] ?? '') : null;
            $fechaVenta = $tipo !== null ? ($data['fecha_venta'] ?? null) : null;

            VerificarTipoYFechaDeVenta::execute($sorteo, $tipo, $fechaVenta);

            $instancia = $sorteo->instancias()->create([
                'nombre' => $data['nombre'],
                'fecha_ejecucion' => Carbon::parse($data['fecha_ejecucion']),
                'estado' => InstanciaStatus::Pendiente,
                'tipo' => $tipo,
                'fecha_venta' => $fechaVenta,
            ]);

            if ($tipo === TipoInstancia::Diaria) {
                ArmarListaPoceada::invalidarListaDeLaFinal($sorteo->id);
            }

            $sorteo->update([
                'instancias_por_sorteo' => max($sorteo->instancias_por_sorteo, $sorteo->instancias()->count()),
            ]);

            PrepararListasDeSorteo::dispatch($sorteo->id)->afterCommit();

            return $instancia;
        });

        return $instancia;
    }
}
