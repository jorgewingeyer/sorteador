<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Enums\ImportStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class UpdateSorteo extends Action
{
    /**
     * Corrige el nombre, la descripción, el diseño de pantalla, el diseño y los firmantes del extracto de un
     * sorteo y, mientras no tenga archivos cargados, su modalidad. Si no se envía un diseño, la modalidad o un
     * dato de los firmantes, se conserva.
     *
     * @param  array{nombre: string, descripcion?: string|null, diseno?: string|null, modalidad?: string, diseno_extracto?: string, firmante_1_nombre?: string|null, firmante_1_cargo?: string|null, firmante_2_nombre?: string|null, firmante_2_cargo?: string|null}  $data
     *
     * @throws ValidationException
     */
    public static function execute(Sorteo $sorteo, array $data): void
    {
        $antes = self::resumen($sorteo);
        $modalidadAntes = $sorteo->modalidad;

        DB::transaction(function () use ($sorteo, $data): void {
            $modalidadNueva = isset($data['modalidad']) ? ModalidadSorteo::from($data['modalidad']) : null;

            if ($modalidadNueva !== null) {
                $instancias = InstanciaSorteo::query()
                    ->where('sorteo_id', $sorteo->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $actual = Sorteo::query()->lockForUpdate()->findOrFail($sorteo->id);

                if ($modalidadNueva !== $actual->modalidad) {
                    ExigirSinSorteoEnCurso::execute($actual->id);

                    self::cambiarModalidad($actual, $instancias, $modalidadNueva);
                }
            }

            $sorteo->update([
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'diseno' => array_key_exists('diseno', $data) ? $data['diseno'] : $sorteo->diseno,
                ...array_intersect_key($data, array_flip(['diseno_extracto', ...Sorteo::FIRMANTES])),
            ]);
        });

        $sorteo->refresh();

        Log::info("Sorteo {$sorteo->id} modificado", [
            'user_id' => Auth::id(),
            'antes' => $antes,
            'despues' => self::resumen($sorteo),
            ...($sorteo->modalidad !== $modalidadAntes ? ['modalidad' => [$modalidadAntes->value, $sorteo->modalidad->value]] : []),
        ]);
    }

    /**
     * Al pasar a Poceada, las diarias quedan sin lista armada: después de confirmar el cambio se
     * despacha el armado, igual que al crear una instancia, para que no queden esperando.
     *
     * @param  Collection<int, InstanciaSorteo>  $instancias
     *
     * @throws ValidationException
     */
    private static function cambiarModalidad(Sorteo $sorteo, $instancias, ModalidadSorteo $modalidadNueva): void
    {
        $tieneCargas = $sorteo->importaciones()->where('status', '!=', ImportStatus::Descartada)->exists();

        if ($tieneCargas) {
            throw ValidationException::withMessages([
                'modalidad' => ['La modalidad no se puede cambiar: el sorteo ya tiene archivos cargados.'],
            ]);
        }

        if ($modalidadNueva === ModalidadSorteo::Poceada) {
            self::volverDiarias($instancias);
        } else {
            foreach ($instancias as $instancia) {
                $instancia->update(['tipo' => null, 'fecha_venta' => null, 'lista_armada_en' => null, 'lista_error' => null, 'lista_fechas_de_venta' => null]);
            }
        }

        $sorteo->update(['modalidad' => $modalidadNueva]);

        if ($modalidadNueva === ModalidadSorteo::Poceada) {
            $sorteoId = $sorteo->id;

            DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new PrepararListasDeSorteo($sorteoId)), report: true));
        }
    }

    /**
     * Las instancias sin tipo pasan a diarias del día en que se ejecutan.
     *
     * @param  Collection<int, InstanciaSorteo>  $instancias
     *
     * @throws ValidationException
     */
    private static function volverDiarias($instancias): void
    {
        $ocupadas = $instancias->filter(fn (InstanciaSorteo $instancia) => $instancia->fecha_venta !== null)
            ->map(fn (InstanciaSorteo $instancia) => $instancia->fecha_venta->toDateString())
            ->all();
        $asignaciones = [];

        foreach ($instancias->whereNull('tipo') as $instancia) {
            $dia = $instancia->fecha_ejecucion->toDateString();

            if (in_array($dia, $ocupadas, true)) {
                throw ValidationException::withMessages([
                    'modalidad' => ['Hay dos instancias el mismo día: indica la fecha de venta de cada una.'],
                ]);
            }

            $ocupadas[] = $dia;
            $asignaciones[$instancia->id] = $dia;
        }

        foreach ($instancias->whereNull('tipo') as $instancia) {
            $instancia->update(['tipo' => TipoInstancia::Diaria, 'fecha_venta' => $asignaciones[$instancia->id]]);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private static function resumen(Sorteo $sorteo): array
    {
        return [...$sorteo->only(['nombre', 'descripcion', ...Sorteo::FIRMANTES]), 'diseno' => $sorteo->diseno?->value, 'diseno_extracto' => $sorteo->diseno_extracto->value];
    }
}
