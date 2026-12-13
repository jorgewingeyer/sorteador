<?php

namespace App\Actions\EntregaPremio;

use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\Sorteo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class GenerateDeliveryReceiptAction
{
    public static function execute(EntregaPremio $entrega): Response
    {
        $entrega->load([
            'ganador.inscripto',
            'ganador.ticketPoceada',
            'ganador.instanciaSorteo.sorteo',
            'ganador.premioInstancia.premio',
        ]);

        /** @var Ganador $ganador */
        $ganador = $entrega->ganador;

        $inscripto = $ganador->inscripto;
        $ticket = $ganador->ticketPoceada;

        $winnerName = $inscripto ? $inscripto->full_name : ($ticket ? 'Portador del ticket' : 'N/A');
        $winnerDni = $inscripto ? $inscripto->dni : 'N/A';
        $winnerPhone = $inscripto ? $inscripto->phone : 'N/A';

        /** @var Sorteo $sorteo */
        $sorteo = $ganador->instanciaSorteo->sorteo;

        $data = [
            'entrega' => $entrega,
            'ganador' => $ganador,
            'winnerName' => $winnerName,
            'winnerDni' => $winnerDni,
            'winnerPhone' => $winnerPhone,
            'premio' => $ganador->premioInstancia->premio,
            'instancia' => $ganador->instanciaSorteo,
            'sorteo' => $sorteo,
            'numeroGanador' => $ganador->carton_number,
            'ticket' => $ticket,
            'logoPath' => public_path('logo-comprobante.png'),
        ];

        $pdf = Pdf::loadView('pdf.delivery-receipt', $data);

        $pdf->setPaper('a4', 'portrait');

        return $pdf->download('recibo-entrega-'.$entrega->id.'.pdf');
    }
}
