<?php

namespace App\Console\Commands;

use App\Actions\Cuentas\RestablecerContrasena;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Restablece la contraseña de un operador que la olvidó: no hay recuperación por correo. Genera una
 * contraseña aleatoria, que se muestra una sola vez y que el operador cambia al ingresar, y cierra todas sus
 * sesiones abiertas. Con --quitar-2fa también desactiva la verificación en dos pasos, para quien perdió el
 * dispositivo y sus códigos de recuperación. Queda en el registro de acciones, sin usuario, con origen consola.
 *
 * Desde el panel lo hace el administrador; este comando es el respaldo del equipo técnico, también para la
 * cuenta del administrador.
 */
class RestablecerOperador extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'operadores:restablecer
        {email : Correo con el que el operador ingresa al panel}
        {--quitar-2fa : También desactiva la verificación en dos pasos}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restablece la contraseña de un operador, que se muestra una sola vez, y cierra sus sesiones';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $operador = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($operador === null) {
            $this->error('No existe un operador con ese correo.');

            return self::FAILURE;
        }

        $quitar2fa = (bool) $this->option('quitar-2fa');
        $contrasena = RestablecerContrasena::execute($operador, null, $quitar2fa);

        Log::warning("Contraseña del operador {$operador->id} restablecida por consola", ['user_id' => $operador->id, 'sin_2fa' => $quitar2fa]);

        $this->info("Contraseña restablecida: {$operador->name} <{$operador->email}>");
        $this->line("Contraseña: {$contrasena}");

        if ($quitar2fa) {
            $this->line('La verificación en dos pasos quedó desactivada: el operador debe volver a activarla en Ajustes.');
        }

        if ($operador->estaDesactivada()) {
            $this->warn('La cuenta está desactivada: no podrá ingresar hasta que el administrador la reactive.');
        }

        $this->warn('Entrégala al operador por un medio seguro: no se vuelve a mostrar ni queda guardada en ningún registro.');
        $this->line('Se cerraron sus sesiones abiertas. Al ingresar tendrá que cambiarla.');

        return self::SUCCESS;
    }
}
