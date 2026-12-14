<?php

namespace App\Policies;

use App\Models\User;

/**
 * Quién gestiona las cuentas del panel: solo el administrador, mientras su cuenta esté activa.
 *
 * Laravel la encuentra sola por el nombre (App\Models\User -> App\Policies\UserPolicy): no se registra en
 * ningún proveedor.
 */
class UserPolicy
{
    /**
     * Ver las cuentas, darlas de alta, restablecer su contraseña, desactivarlas y reactivarlas.
     */
    public function administrar(User $user): bool
    {
        return $user->es_administrador && ! $user->estaDesactivada();
    }
}
