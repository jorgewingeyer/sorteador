<?php

namespace App\Listeners;

use App\Actions\Sistema\EstadoDeLaCola;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;

/**
 * RegistrarActividadDeLaCola
 *
 * Anota cuándo el worker tomó o terminó un trabajo, para que EstadoDeLaCola distinga una cola ocupada de
 * una detenida.
 */
class RegistrarActividadDeLaCola
{
    public function handle(JobProcessing|JobProcessed $event): void
    {
        EstadoDeLaCola::registrarActividad();
    }
}
