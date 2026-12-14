<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cierra las sesiones abiertas de una cuenta en todas las computadoras: borra las que guarda la base y
 * anula el token de "recordarme". Con otro almacenamiento de sesiones, las cierra el cambio de contraseña o
 * la desactivación en el siguiente pedido de esa cuenta.
 */
abstract class CerrarSesiones extends Action
{
    public static function execute(User $cuenta): void
    {
        $cuenta->forceFill(['remember_token' => null])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $cuenta->id)->delete();
        }
    }
}
