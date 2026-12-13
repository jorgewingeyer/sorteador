<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\InstanciaStatus;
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
    public const INSTANCIA_CAMBIADA = 'La instancia cambió mientras la editabas: vuelve a intentarlo.';

    /**
     * Corrige el nombre y la fecha de una instancia que no finalizó y, en un sorteo Poceada,
     * su tipo y su fecha de venta. Si estos cambian, la lista armada queda desactualizada y se vuelve a armar,
     * y también la de la final: cambian las fechas de venta que participan de la promoción.
     *
     * Solo si cambian el tipo o la fecha de venta (según una lectura previa sin bloqueo) bloquea primero las
     * instancias pendientes y la editada, por id, y después el sorteo (orden común: instancias, sorteo, carga),
     * porque puede tener que desactualizar la lista de la final. Si con todo bloqueado resulta que cambian y la
     * lectura previa decía que no (otra edición de la misma instancia en el medio), pide volver a intentarlo.
     *
     * @param  array{nombre: string, fecha_ejecucion: string, tipo?: string|null, fecha_venta?: string|null}  $data
     *
     * @throws ValidationException
     */
    public static function execute(InstanciaSorteo $instancia, array $data): void
    {
        $bloquearPendientes = isset($data['tipo']) && self::cambiaTipoOFecha(InstanciaSorteo::query()->findOrFail($instancia->id), $data);

        DB::transaction(function () use ($instancia, $data, $bloquearPendientes): void {
            if ($bloquearPendientes) {
                self::bloquearPendientesYLaEditada($instancia);
            }

            EnsureInstanciaEditable::execute($instancia);

            $sorteo = Sorteo::query()->lockForUpdate()->findOrFail($instancia->sorteo_id);
            $instancia->refresh();

            $antes = self::resumen($instancia, $sorteo->esPoceada());
            $cambios = [
                'nombre' => $data['nombre'],
                'fecha_ejecucion' => Carbon::parse($data['fecha_ejecucion']),
            ];
            $listaDesactualizada = $sorteo->esPoceada() && isset($data['tipo']) && self::cambiaTipoOFecha($instancia, $data);

            if ($listaDesactualizada) {
                if (! $bloquearPendientes) {
                    throw ValidationException::withMessages(['error' => [self::INSTANCIA_CAMBIADA]]);
                }

                [$tipo, $fechaVenta] = self::tipoYFechaPedidos($data);

                VerificarTipoYFechaDeVenta::execute($sorteo, $tipo, $fechaVenta, $instancia->id);

                if ($instancia->ganadores()->exists()) {
                    throw ValidationException::withMessages([
                        'error' => ['La instancia ya tiene ganadores: no se puede cambiar el tipo ni la fecha de venta.'],
                    ]);
                }

                $cambios += ['tipo' => $tipo, 'fecha_venta' => $fechaVenta, 'lista_armada_en' => null, 'lista_error' => null, 'lista_fechas_de_venta' => null];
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

            // Basta con armar la editada: si la final quedó desactualizada, se vuelve a armar cuando la
            // editada (una diaria pendiente) termine; si la editada pasó a ser la final, este trabajo la arma.
            if ($listaDesactualizada) {
                PrepararListasDeSorteo::dispatch($sorteo->id, $instancia->id)->afterCommit();
            }
        });
    }

    /**
     * Si los datos cambian el tipo o la fecha de venta de la instancia. Solo llegan en Poceada.
     *
     * @param  array{tipo?: string|null, fecha_venta?: string|null}  $data
     */
    private static function cambiaTipoOFecha(InstanciaSorteo $instancia, array $data): bool
    {
        [$tipo, $fechaVenta] = self::tipoYFechaPedidos($data);

        return $tipo !== $instancia->tipo || $fechaVenta !== $instancia->fecha_venta?->toDateString();
    }

    /**
     * @param  array{tipo?: string|null, fecha_venta?: string|null}  $data
     * @return array{0: TipoInstancia, 1: string|null}
     */
    private static function tipoYFechaPedidos(array $data): array
    {
        $tipo = TipoInstancia::from($data['tipo']);

        return [$tipo, $tipo === TipoInstancia::Final ? null : ($data['fecha_venta'] ?? null)];
    }

    /**
     * Bloquea, por id, las instancias pendientes del sorteo y la editada, aunque ya haya finalizado: así
     * nunca se bloquea una instancia fuera de orden (EnsureInstanciaEditable la rechaza después).
     */
    private static function bloquearPendientesYLaEditada(InstanciaSorteo $instancia): void
    {
        InstanciaSorteo::query()
            ->where('sorteo_id', $instancia->sorteo_id)
            ->where(fn ($query) => $query->where('estado', InstanciaStatus::Pendiente)->orWhere('id', $instancia->id))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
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
