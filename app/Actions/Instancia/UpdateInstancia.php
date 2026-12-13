<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class UpdateInstancia extends Action
{
    /**
     * Corrige el nombre y la fecha de una instancia que no finalizó y, en un sorteo Poceada,
     * su tipo y su fecha de venta. Si estos cambian, la lista armada queda desactualizada y se vuelve a armar,
     * y también la de la final: cambian las fechas de venta que participan de la promoción.
     *
     * En Poceada bloquea primero las instancias pendientes y después el sorteo (orden común: instancias,
     * sorteo, carga), porque puede tener que desactualizar la lista de la final.
     *
     * @param  array{nombre: string, fecha_ejecucion: string, tipo?: string|null, fecha_venta?: string|null}  $data
     *
     * @throws ValidationException
     */
    public static function execute(InstanciaSorteo $instancia, array $data): void
    {
        $listaDesactualizada = false;

        DB::transaction(function () use ($instancia, $data, &$listaDesactualizada): void {
            if (Sorteo::query()->findOrFail($instancia->sorteo_id)->esPoceada()) {
                ConfirmarImportacionPoceada::bloquearInstanciasPendientes($instancia->sorteo_id);
            }

            EnsureInstanciaEditable::execute($instancia);

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($instancia->sorteo_id);
            $instancia->refresh();

            $antes = self::resumen($instancia, $sorteo->esPoceada());
            $cambios = [
                'nombre' => $data['nombre'],
                'fecha_ejecucion' => Carbon::parse($data['fecha_ejecucion']),
            ];

            if ($sorteo->esPoceada() && isset($data['tipo'])) {
                $tipo = TipoInstancia::from($data['tipo']);
                $fechaVenta = $tipo === TipoInstancia::Final ? null : ($data['fecha_venta'] ?? null);

                $cambioTipoOFecha = $tipo !== $instancia->tipo
                    || $fechaVenta !== $instancia->fecha_venta?->toDateString();

                if ($cambioTipoOFecha) {
                    VerificarTipoYFechaDeVenta::execute($sorteo, $tipo, $fechaVenta, $instancia->id);

                    if ($instancia->ganadores()->exists()) {
                        throw ValidationException::withMessages([
                            'error' => ['La instancia ya tiene ganadores: no se puede cambiar el tipo ni la fecha de venta.'],
                        ]);
                    }

                    $cambios += ['tipo' => $tipo, 'fecha_venta' => $fechaVenta, 'lista_armada_en' => null, 'lista_error' => null];
                    $listaDesactualizada = true;
                }
            }

            $instancia->update($cambios);

            if ($listaDesactualizada) {
                ArmarListaPoceada::invalidarListaDeLaFinal($sorteo->id);
            }

            // La fecha habilita el sorteo: queda registro de quién la cambió.
            Log::info("Instancia {$instancia->id} modificada", [
                'user_id' => Auth::id(),
                'antes' => $antes,
                'despues' => self::resumen($instancia, $sorteo->esPoceada()),
            ]);

            if ($listaDesactualizada) {
                PrepararListasDeSorteo::dispatch($sorteo->id, $instancia->id)->afterCommit();
                ConfirmarImportacionPoceada::despacharArmadoDeListas($sorteo->id);
            }
        });
    }

    /**
     * @return array<string, string|null>
     */
    private static function resumen(InstanciaSorteo $instancia, bool $conTipoYFechaDeVenta): array
    {
        $resumen = [
            'nombre' => $instancia->nombre,
            'fecha_ejecucion' => $instancia->fecha_ejecucion->format('d/m/Y H:i'),
        ];

        if ($conTipoYFechaDeVenta) {
            $resumen += [
                'tipo' => $instancia->tipo?->value,
                'fecha_venta' => $instancia->fecha_venta?->toDateString(),
            ];
        }

        return $resumen;
    }
}
