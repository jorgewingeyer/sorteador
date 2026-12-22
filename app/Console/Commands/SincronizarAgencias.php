<?php

namespace App\Console\Commands;

use App\Actions\Agencias\SincronizarAgencias as Sincronizacion;
use App\Exceptions\AgenciasNoDisponibles;
use Illuminate\Console\Command;

/**
 * Actualiza el catálogo de agencias desde el servicio de la Lotería y completa la localidad de los tickets que
 * no la tienen. Sirve al instalar o actualizar el sistema, para completar los tickets ya cargados.
 */
class SincronizarAgencias extends Command
{
    /**
     * @var string
     */
    protected $signature = 'agencias:sincronizar';

    /**
     * @var string
     */
    protected $description = 'Trae las agencias y subagencias del servicio de la Lotería y completa la localidad de los tickets.';

    public function handle(): int
    {
        try {
            $resultado = Sincronizacion::execute();
        } catch (AgenciasNoDisponibles $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Agencias y subagencias actualizadas: {$resultado['agencias']}.");

        if ($resultado['omitidas'] > 0) {
            $this->warn("Omitidas por datos incompletos: {$resultado['omitidas']}.");
        }

        $this->info("Tickets que recibieron su localidad: {$resultado['tickets_completados']}.");

        return self::SUCCESS;
    }
}
