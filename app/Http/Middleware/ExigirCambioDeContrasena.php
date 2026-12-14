<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta con contraseña generada por el sistema (alta o restablecimiento) no usa el panel hasta
 * cambiarla: cada página la lleva a "Cambiar contraseña" y los pedidos JSON se rechazan. Se aplica a las rutas
 * del panel y de ajustes, no a la pantalla pública ni a cerrar sesión.
 */
class ExigirCambioDeContrasena
{
    public const CAMBIO_PENDIENTE = 'Antes de continuar tienes que cambiar tu contraseña.';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cuenta = $request->user();

        if (! $cuenta instanceof User || ! $cuenta->debe_cambiar_contrasena) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => self::CAMBIO_PENDIENTE], Response::HTTP_CONFLICT);
        }

        return redirect()->route('contrasena.cambiar');
    }
}
