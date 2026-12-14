<?php

namespace App\Actions\Cuentas;

use App\Actions\Action;
use App\Models\RegistroAccion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Desactiva una cuenta: no puede volver a ingresar y se cierran sus sesiones abiertas. No se borra, porque
 * ganadores, entregas, auditorías y registros guardan quién hizo cada cosa. La del administrador no se
 * puede desactivar.
 */
abstract class DesactivarCuenta extends Action
{
    public const ES_ADMINISTRADOR = 'La cuenta del administrador no se puede desactivar.';

    public const YA_DESACTIVADA = 'La cuenta ya está desactivada.';

    /**
     * Lo que ve la persona de una cuenta desactivada al ingresar o en su próximo pedido.
     */
    public const AVISO_AL_INGRESAR = 'La cuenta está desactivada. Consulta con el administrador.';

    /**
     * @throws ValidationException Si es la del administrador o ya está desactivada.
     */
    public static function execute(User $cuenta, User $autor): void
    {
        DB::transaction(function () use ($cuenta, $autor): void {
            $actual = User::query()->lockForUpdate()->findOrFail($cuenta->id);

            if ($actual->es_administrador) {
                throw ValidationException::withMessages(['cuenta' => [self::ES_ADMINISTRADOR]]);
            }

            if ($actual->estaDesactivada()) {
                throw ValidationException::withMessages(['cuenta' => [self::YA_DESACTIVADA]]);
            }

            $actual->forceFill(['desactivada_en' => now()])->save();

            CerrarSesiones::execute($actual);

            RegistrarAccionDeCuenta::execute(RegistroAccion::CUENTA_DESACTIVADA, $actual, $autor);
        });
    }
}
