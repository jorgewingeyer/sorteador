<?php

namespace App\Console\Commands;

use App\Actions\Cuentas\CrearCuenta;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Da de alta a un operador del panel con una contraseña aleatoria, que se muestra una sola vez y que el
 * operador cambia al ingresar. Queda en el registro de acciones, sin usuario, con origen consola.
 *
 * Las cuentas las crea el administrador desde el panel; este comando es el respaldo del equipo técnico. Con
 * --administrador crea al administrador en una instalación nueva, si todavía no hay uno.
 */
class CrearOperador extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'operadores:crear
        {email : Correo con el que el operador ingresa al panel}
        {nombre : Nombre completo del operador}
        {--administrador : Crea al administrador de cuentas, si todavía no hay uno}';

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

        $administrador = (bool) $this->option('administrador');

        try {
            ['cuenta' => $operador, 'contrasena' => $contrasena] = CrearCuenta::execute($datos['email'], $datos['nombre'], null, $administrador);
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info(($administrador ? 'Administrador creado' : 'Operador creado').": {$operador->name} <{$operador->email}>");
        $this->line("Contraseña: {$contrasena}");
        $this->warn('Entrégala por un medio seguro: no se vuelve a mostrar ni queda guardada en ningún registro.');
        $this->line('Al ingresar tendrá que cambiarla. Después puede activar la verificación en dos pasos en Ajustes.');

        return self::SUCCESS;
    }
}
