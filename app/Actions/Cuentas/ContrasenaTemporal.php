<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use Illuminate\Support\Str;

/**
 * Contraseña que el sistema genera al dar de alta una cuenta o al restablecerla: 24 caracteres entre
 * letras mayúsculas, minúsculas y números. Se muestra una sola vez y la persona la cambia al ingresar.
 */
abstract class ContrasenaTemporal extends Action
{
    public const LARGO = 24;

    public static function generar(): string
    {
        return Str::password(self::LARGO, symbols: false);
    }
}
