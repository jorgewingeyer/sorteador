<?php

namespace App\Jobs;

use App\Actions\Agencias\SincronizarAgencias;
use App\Exceptions\AgenciasNoDisponibles;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Actualiza el catálogo de agencias (SincronizarAgencias) al recibir un archivo de Poceada. Se encola antes
 * que los bloques del archivo, así sus tickets toman la localidad del catálogo recién traído.
 *
 * Si el servicio no está disponible no reintenta ni falla: la carga sigue con el catálogo que ya había, el
 * desglose del archivo muestra los puntos de venta sin localidad y el operador puede actualizar las agencias
 * desde el panel. Mientras uno espera en la cola, otro no se encola.
 */
class SincronizarAgenciasAlCargar implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** La primera vez completa todos los tickets ya cargados: más de un millón tarda alrededor de un minuto. */
    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function handle(): void
    {
        try {
            SincronizarAgencias::execute();
        } catch (AgenciasNoDisponibles $e) {
            Log::warning('No se actualizó el catálogo de agencias al cargar un archivo de Poceada: '.$e->getMessage());
        }
    }
}
