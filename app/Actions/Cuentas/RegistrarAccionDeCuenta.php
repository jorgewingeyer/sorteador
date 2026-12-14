<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Deja en `registro_acciones` y en el registro de la aplicación una acción sobre una cuenta: quién la hizo
 * (nadie si fue por consola), sobre qué cuenta y desde dónde. Nunca guarda contraseñas.
 */
abstract class RegistrarAccionDeCuenta extends Action
{
    /**
     * @param  array<string, mixed>  $detalle  Datos propios de la acción, además del correo, el nombre y el origen.
     */
    public static function execute(string $tipo, User $cuenta, ?User $autor, array $detalle = []): RegistroAccion
    {
        $registro = RegistroAccion::create([
            'tipo' => $tipo,
            'user_id' => $autor?->id,
            'cuenta_id' => $cuenta->id,
            'detalle' => [
                'correo' => $cuenta->email,
                'nombre' => $cuenta->name,
                'origen' => $autor === null ? 'consola' : 'panel',
                ...$detalle,
            ],
        ]);

        Log::info("Cuenta {$cuenta->id}: {$tipo}", [
            'registro_accion_id' => $registro->id,
            'user_id' => $autor?->id,
            'cuenta_id' => $cuenta->id,
        ]);

        return $registro;
    }
}
