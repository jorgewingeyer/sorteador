<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Da de alta una cuenta con una contraseña generada, que se devuelve una sola vez y no queda guardada en
 * ningún registro. La persona tiene que cambiarla al ingresar. El correo se guarda en minúsculas, como lo
 * busca el ingreso, y queda verificado.
 *
 * Desde el panel la crea el administrador; por consola, el equipo técnico (sin usuario). Solo por consola
 * se puede crear al administrador, y únicamente si no hay otro.
 */
abstract class CrearCuenta extends Action
{
    public const YA_HAY_ADMINISTRADOR = 'Ya existe un administrador.';

    /**
     * @return array{cuenta: User, contrasena: string}
     *
     * @throws ValidationException Si se pide un administrador y ya hay uno.
     */
    public static function execute(string $email, string $nombre, ?User $autor, bool $administrador = false): array
    {
        $contrasena = ContrasenaTemporal::generar();

        $cuenta = DB::transaction(function () use ($email, $nombre, $autor, $administrador, $contrasena): User {
            if ($administrador && User::query()->where('es_administrador', true)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['email' => [self::YA_HAY_ADMINISTRADOR]]);
            }

            $cuenta = new User([
                'name' => trim($nombre),
                'email' => Str::lower(trim($email)),
                'password' => $contrasena,
            ]);
            $cuenta->forceFill([
                'email_verified_at' => now(),
                'debe_cambiar_contrasena' => true,
                'es_administrador' => $administrador,
            ])->save();

            RegistrarAccionDeCuenta::execute(RegistroAccion::CUENTA_CREADA, $cuenta, $autor);

            return $cuenta;
        });

        return ['cuenta' => $cuenta, 'contrasena' => $contrasena];
    }
}
