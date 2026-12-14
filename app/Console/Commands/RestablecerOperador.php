<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Restablece la contraseña de un operador que la olvidó: no hay recuperación por correo. Genera una
 * contraseña aleatoria, que se muestra una sola vez, y cierra todas las sesiones abiertas del operador.
 * Con --quitar-2fa también desactiva la verificación en dos pasos, para quien perdió el dispositivo y sus
 * códigos de recuperación.
 */
class RestablecerOperador extends Command
{
    /**
     * Largo de la contraseña generada: letras mayúsculas, minúsculas y números.
     */
    private const LARGO_DE_LA_CONTRASENA = 24;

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

        $contrasena = Str::password(self::LARGO_DE_LA_CONTRASENA, symbols: false);
        $quitar2fa = (bool) $this->option('quitar-2fa');

        DB::transaction(function () use ($operador, $contrasena, $quitar2fa): void {
            $operador->forceFill([
                'password' => $contrasena,
                'remember_token' => null,
                ...($quitar2fa ? ['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null] : []),
            ])->save();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $operador->id)->delete();
            }
        });

        Log::warning("Contraseña del operador {$operador->id} restablecida por consola", ['user_id' => $operador->id, 'sin_2fa' => $quitar2fa]);

        $this->info("Contraseña restablecida: {$operador->name} <{$operador->email}>");
        $this->line("Contraseña: {$contrasena}");

        if ($quitar2fa) {
            $this->line('La verificación en dos pasos quedó desactivada: el operador debe volver a activarla en Ajustes.');
        }

        $this->warn('Entrégala al operador por un medio seguro: no se vuelve a mostrar ni queda guardada en ningún registro.');
        $this->line('Se cerraron sus sesiones abiertas. Al ingresar, puede cambiarla en Ajustes > Contraseña.');

        return self::SUCCESS;
    }
}
