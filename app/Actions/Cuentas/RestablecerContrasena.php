<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Restablece la contraseña de una cuenta que la olvidó: no hay recuperación por correo. Genera una nueva,
 * que se devuelve una sola vez, cierra las sesiones abiertas de la cuenta y le pide cambiarla al ingresar.
 * Con $quitarDosPasos también desactiva la verificación en dos pasos, para quien perdió el dispositivo y sus
 * códigos de recuperación.
 */
abstract class RestablecerContrasena extends Action
{
    public static function execute(User $cuenta, ?User $autor, bool $quitarDosPasos = false): string
    {
        $contrasena = ContrasenaTemporal::generar();

        DB::transaction(function () use ($cuenta, $autor, $quitarDosPasos, $contrasena): void {
            $cuenta->forceFill([
                'password' => $contrasena,
                'debe_cambiar_contrasena' => true,
                ...($quitarDosPasos ? ['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null] : []),
            ])->save();

            CerrarSesiones::execute($cuenta);

            RegistrarAccionDeCuenta::execute(RegistroAccion::CONTRASENA_RESTABLECIDA, $cuenta, $autor, [
                'sin_dos_pasos' => $quitarDosPasos,
            ]);
        });

        return $contrasena;
    }
}
