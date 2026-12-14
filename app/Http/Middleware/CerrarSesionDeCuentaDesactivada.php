<?php

namespace App\Http\Middleware;

use App\Actions\Cuentas\DesactivarCuenta;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de una cuenta que el administrador desactivó mientras estaba conectada, en su próximo
 * pedido, sea cual sea el almacenamiento de sesiones. La desactivación ya borra las sesiones guardadas en la
 * base; esto cubre las demás.
 */
class CerrarSesionDeCuentaDesactivada
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $cuenta = $request->user();

        if (! $cuenta instanceof User || ! $cuenta->estaDesactivada()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => DesactivarCuenta::AVISO_AL_INGRESAR], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->route('login')->withErrors(['email' => DesactivarCuenta::AVISO_AL_INGRESAR]);
    }
}
