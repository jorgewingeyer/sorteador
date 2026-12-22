<?php

namespace App\Http\Controllers;

use App\Actions\Agencias\SincronizarAgencias;
use App\Exceptions\AgenciasNoDisponibles;
use Illuminate\Http\RedirectResponse;

class AgenciasController extends Controller
{
    /**
     * Actualiza el catálogo de agencias desde el servicio de la Lotería, a pedido del operador.
     */
    public function sincronizar(): RedirectResponse
    {
        try {
            $resultado = SincronizarAgencias::execute();
        } catch (AgenciasNoDisponibles $e) {
            return back()->with('error', 'No se pudieron actualizar las agencias. '.$e->getMessage());
        }

        $mensaje = 'Agencias actualizadas: '.number_format($resultado['agencias'], 0, ',', '.').'.';

        if ($resultado['tickets_completados'] > 0) {
            $mensaje .= ' Tickets que recibieron su localidad: '.number_format($resultado['tickets_completados'], 0, ',', '.').'.';
        }

        return back()->with('status', $mensaje);
    }
}
