<?php

namespace App\Console\Commands;

use App\Models\EntregaPremio;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Pasa al disco privado las fotos de entregas que quedaron en el disco público.
 *
 * Las fotos anteriores al 02/12/2026 se guardaban en storage/app/public y el servidor web las
 * servía sin sesión por /storage. Cada foto se copia a la misma ruta del disco privado, que es la
 * que figura en la base, se compara el SHA-256 de las dos copias y solo entonces se borra la pública.
 */
class MoverEvidenciasDeEntregas extends Command
{
    private const CARPETA = 'evidencia_entregas';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'entregas:mover-evidencias
        {--dry-run : Informa qué haría sin copiar ni borrar nada}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mueve las fotos de entregas del disco público al privado, verificando el SHA-256 de cada copia';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $publico = Storage::disk('public');
        $privado = Storage::disk('local');
        $ensayo = (bool) $this->option('dry-run');

        if ($ensayo) {
            $this->warn('Ensayo: no se copia ni se borra ningún archivo.');
        }

        $cuentas = ['movidas' => 0, 'ya_estaban' => 0, 'faltan' => 0, 'con_error' => 0];
        $rutasDeEntregas = [];

        EntregaPremio::query()
            ->whereNotNull('foto_evidencia_path')
            ->where('foto_evidencia_path', '!=', '')
            ->lazyById()
            ->each(function (EntregaPremio $entrega) use ($publico, $privado, $ensayo, &$cuentas, &$rutasDeEntregas): void {
                $ruta = $entrega->foto_evidencia_path;
                $rutasDeEntregas[$ruta] = true;

                $resultado = $this->mover($entrega, $ruta, $publico, $privado, $ensayo);
                $cuentas[$resultado]++;
            });

        $sinEntrega = collect($publico->allFiles(self::CARPETA))
            ->reject(fn (string $ruta): bool => isset($rutasDeEntregas[$ruta]))
            ->count();

        $this->newLine();
        $this->info(($ensayo ? 'Se moverían' : 'Movidas').": {$cuentas['movidas']}");
        $this->info("Ya estaban en el disco privado: {$cuentas['ya_estaban']}");
        $this->info("Faltan (no están en ningún disco): {$cuentas['faltan']}");

        if ($cuentas['con_error'] > 0) {
            $this->error("Con error (no se borró la copia pública): {$cuentas['con_error']}");
        }

        if ($sinEntrega > 0) {
            $this->warn("Archivos en el disco público sin entrega asociada (no se tocan): {$sinEntrega}");
        }

        return $cuentas['con_error'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return 'movidas'|'ya_estaban'|'faltan'|'con_error'
     */
    private function mover(EntregaPremio $entrega, string $ruta, Filesystem $publico, Filesystem $privado, bool $ensayo): string
    {
        $estaEnElPublico = $publico->exists($ruta);
        $estaEnElPrivado = $privado->exists($ruta);

        if (! $estaEnElPublico) {
            if ($estaEnElPrivado) {
                return 'ya_estaban';
            }

            $this->warn("Entrega {$entrega->id}: falta la foto {$ruta}.");

            return 'faltan';
        }

        if ($estaEnElPrivado && ! $this->sonIguales($ruta, $publico, $privado)) {
            $this->error("Entrega {$entrega->id}: {$ruta} está en los dos discos con contenido distinto. Revísala a mano.");

            return 'con_error';
        }

        if ($ensayo) {
            $this->line("Entrega {$entrega->id}: se movería {$ruta}.");

            return 'movidas';
        }

        if (! $estaEnElPrivado && ! $this->copiar($ruta, $publico, $privado)) {
            $this->error("Entrega {$entrega->id}: no se pudo copiar {$ruta} al disco privado.");

            return 'con_error';
        }

        if (! $this->sonIguales($ruta, $publico, $privado)) {
            $privado->delete($ruta);
            $this->error("Entrega {$entrega->id}: la copia de {$ruta} no coincide con el original. Se dejó la pública.");

            return 'con_error';
        }

        if (! $publico->delete($ruta)) {
            $this->error("Entrega {$entrega->id}: {$ruta} se copió pero no se pudo borrar del disco público.");

            return 'con_error';
        }

        $this->line("Entrega {$entrega->id}: movida {$ruta}.");

        return 'movidas';
    }

    private function copiar(string $ruta, Filesystem $publico, Filesystem $privado): bool
    {
        $origen = $publico->readStream($ruta);

        if (! is_resource($origen)) {
            return false;
        }

        try {
            return $privado->writeStream($ruta, $origen);
        } finally {
            if (is_resource($origen)) {
                fclose($origen);
            }
        }
    }

    private function sonIguales(string $ruta, Filesystem $publico, Filesystem $privado): bool
    {
        $original = $this->sha256($publico, $ruta);

        return $original !== null && $original === $this->sha256($privado, $ruta);
    }

    private function sha256(Filesystem $disco, string $ruta): ?string
    {
        $flujo = $disco->readStream($ruta);

        if (! is_resource($flujo)) {
            return null;
        }

        try {
            $contexto = hash_init('sha256');
            hash_update_stream($contexto, $flujo);

            return hash_final($contexto);
        } finally {
            fclose($flujo);
        }
    }
}
