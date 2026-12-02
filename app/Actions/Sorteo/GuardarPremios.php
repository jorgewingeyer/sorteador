<?php

namespace App\Actions\Sorteo;

use App\Actions\Action;
use App\Actions\Instancia\EnsureInstanciaEditable;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class GuardarPremios extends Action
{
    /**
     * Reemplaza los premios de las instancias elegidas, en el orden dado. Todo o nada.
     *
     * @param  array<int, int>  $instanciaIds
     * @param  array<int, array{premio_id: int|null, nombre: string, cantidad: int}>  $premios
     *
     * @throws ValidationException Si alguna instancia finalizó o ya tiene ganadores.
     */
    public static function execute(Sorteo $sorteo, array $instanciaIds, array $premios): void
    {
        DB::transaction(function () use ($sorteo, $instanciaIds, $premios): void {
            $instancias = $sorteo->instancias()->whereKey($instanciaIds)->orderBy('id')->get();

            foreach ($instancias as $instancia) {
                EnsureInstanciaEditable::execute($instancia);

                if ($instancia->ganadores()->exists()) {
                    throw ValidationException::withMessages([
                        'instancias' => ["{$instancia->nombre} ya tiene ganadores: sus premios no se pueden reemplazar."],
                    ]);
                }
            }

            $asignaciones = collect($premios)->values()->map(fn (array $premio, int $indice): array => [
                'premio_id' => $premio['premio_id'] ?? self::premioPorNombre($premio['nombre'])->id,
                'posicion' => $indice + 1,
                'cantidad' => $premio['cantidad'],
            ]);

            foreach ($instancias as $instancia) {
                $antes = self::resumen($instancia);

                $instancia->premiosInstancia()->delete();
                $instancia->premiosInstancia()->createMany($asignaciones->all());

                Log::info("Premios de la instancia {$instancia->id} modificados", [
                    'user_id' => Auth::id(),
                    'antes' => $antes,
                    'despues' => self::resumen($instancia),
                ]);
            }
        });
    }

    private static function premioPorNombre(string $nombre): Premio
    {
        return Premio::whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->orderBy('id')->first()
            ?? Premio::create(['nombre' => $nombre]);
    }

    /**
     * @return array<int, string>
     */
    private static function resumen(InstanciaSorteo $instancia): array
    {
        return $instancia->premiosInstancia()->with('premio')->orderBy('posicion')->get()
            ->map(fn (PremioInstancia $asignado): string => "{$asignado->posicion}. {$asignado->premio->nombre} x{$asignado->cantidad}")
            ->all();
    }
}
