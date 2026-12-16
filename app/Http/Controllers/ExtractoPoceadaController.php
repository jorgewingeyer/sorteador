<?php

namespace App\Http\Controllers;

use App\Actions\Poceada\DescargarExtractoPoceada;
use App\Actions\Poceada\ExtractoPoceada;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Http\Response;

class ExtractoPoceadaController extends Controller
{
    /**
     * Descarga el extracto de ganadores de una instancia de Estímulo Poceada finalizada. El de la final
     * incluye los ganadores de todo el sorteo.
     */
    public function show(InstanciaSorteo $instancia): Response
    {
        abort_unless(ExtractoPoceada::disponible($instancia), 404);

        return DescargarExtractoPoceada::execute($instancia);
    }

    /**
     * Descarga el extracto final de un sorteo de Estímulo Poceada con todas sus instancias finalizadas, tenga
     * final o no.
     */
    public function final(Sorteo $sorteo): Response
    {
        abort_unless(ExtractoPoceada::finalDisponible($sorteo), 404);

        return DescargarExtractoPoceada::extractoFinal($sorteo);
    }
}
