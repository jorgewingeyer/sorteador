<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Da de alta a un operador del panel con una contraseña aleatoria, que se muestra una sola vez.
 *
 * El registro está cerrado: este es el camino para crear cuentas fuera del entorno de desarrollo.
 */
class CrearOperador extends Command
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
    protected $signature = 'operadores:crear
        {email : Correo con el que el operador ingresa al panel}
        {nombre : Nombre completo del operador}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Crea un operador del panel con una contraseña aleatoria que se muestra una sola vez';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $datos = [
            'email' => Str::lower(trim((string) $this->argument('email'))),
            'nombre' => trim((string) $this->argument('nombre')),
        ];

        $validador = Validator::make($datos, [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'nombre' => ['required', 'string', 'max:255'],
        ], [
            'email.unique' => 'Ya existe un operador con ese correo.',
        ], [
            'email' => 'correo electrónico',
            'nombre' => 'nombre',
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $contrasena = Str::password(self::LARGO_DE_LA_CONTRASENA, symbols: false);

        $operador = new User([
            'name' => $datos['nombre'],
            'email' => $datos['email'],
            'password' => $contrasena,
        ]);
        $operador->forceFill(['email_verified_at' => now()])->save();

        $this->info("Operador creado: {$operador->name} <{$operador->email}>");
        $this->line("Contraseña: {$contrasena}");
        $this->warn('Entrégala al operador por un medio seguro: no se vuelve a mostrar ni queda guardada en ningún registro.');
        $this->line('Al ingresar, el operador puede cambiarla en Ajustes > Contraseña y activar la verificación en dos pasos.');

        return self::SUCCESS;
    }
}
