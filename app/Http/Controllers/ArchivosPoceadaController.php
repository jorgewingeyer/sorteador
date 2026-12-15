<?php

namespace App\Http\Controllers;

use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\DescartarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Http\Requests\Poceada\ConfirmarArchivoRequest;
use App\Http\Requests\Poceada\ImportarArchivoRequest;
use App\Models\ImportLog;
use App\Models\Sorteo;
use Illuminate\Http\RedirectResponse;

class ArchivosPoceadaController extends Controller
{
    public function store(ImportarArchivoRequest $request, Sorteo $sorteo): RedirectResponse
    {
        ImportarArchivoPoceada::execute($request->file('file'), $sorteo);

        return back()->with('status', 'Archivo recibido: se está procesando.');
    }

    public function confirmar(ConfirmarArchivoRequest $request, ImportLog $importLog): RedirectResponse
    {
        $this->abortarSiNoEsPoceada($importLog);

        ConfirmarImportacionPoceada::execute($importLog, $request->diariasSorteadas(), $request->descartarTicketsDeDiariasSorteadas());

        return back()->with('status', $importLog->refresh()->fechas_descartadas
            ? 'Archivo confirmado, sin los tickets de diarias ya sorteadas.'
            : 'Archivo confirmado.');
    }

    public function descartar(ImportLog $importLog): RedirectResponse
    {
        $this->abortarSiNoEsPoceada($importLog);

        DescartarImportacionPoceada::execute($importLog);

        return back()->with('status', 'Archivo descartado.');
    }

    private function abortarSiNoEsPoceada(ImportLog $importLog): void
    {
        abort_unless($importLog->sorteo?->esPoceada(), 404);
    }
}
