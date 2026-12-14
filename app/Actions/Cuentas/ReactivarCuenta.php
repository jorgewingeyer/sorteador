<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vuelve a habilitar una cuenta desactivada, con la misma contraseña que tenía. Si la persona no la
 * recuerda, se restablece aparte.
 */
abstract class ReactivarCuenta extends Action
{
    public const YA_ACTIVA = 'La cuenta ya está activa.';

    /**
     * @throws ValidationException Si la cuenta no está desactivada.
     */
    public static function execute(User $cuenta, User $autor): void
    {
        DB::transaction(function () use ($cuenta, $autor): void {
            $actual = User::query()->lockForUpdate()->findOrFail($cuenta->id);

            if (! $actual->estaDesactivada()) {
                throw ValidationException::withMessages(['cuenta' => [self::YA_ACTIVA]]);
            }

            $actual->forceFill(['desactivada_en' => null])->save();

            RegistrarAccionDeCuenta::execute(RegistroAccion::CUENTA_REACTIVADA, $actual, $autor);
        });
    }
}
