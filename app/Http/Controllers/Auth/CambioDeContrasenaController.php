<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CambiarContrasenaRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cambio de contraseña obligatorio después de un alta o un restablecimiento: la contraseña generada la vio
 * quien la entregó, así que la persona la reemplaza por una propia antes de usar el panel.
 */
class CambioDeContrasenaController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->debe_cambiar_contrasena) {
            return to_route('sorteo');
        }

        return Inertia::render('auth/cambiar-contrasena');
    }

    public function update(CambiarContrasenaRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'password' => $request->validated('password'),
            'debe_cambiar_contrasena' => false,
        ])->save();

        return to_route('sorteo')->with('success', 'Contraseña actualizada.');
    }
}
