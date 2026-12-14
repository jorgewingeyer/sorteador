<?php

namespace App\Http\Requests\Cuentas;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RestablecerContrasenaRequest extends FormRequest
{
    public const PROPIA = 'Para cambiar tu contraseña usa Ajustes > Contraseña.';

    public const DESACTIVADA = 'La cuenta está desactivada: reactívala antes de restablecer la contraseña.';

    /**
     * El acceso lo controla la ruta: solo el administrador llega hasta acá.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'quitar_dos_pasos' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * La propia contraseña se cambia en Ajustes, conociendo la actual; una cuenta desactivada no puede
     * ingresar, así que primero se reactiva.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $cuenta = $this->route('cuenta');

                if (! $cuenta instanceof User) {
                    return;
                }

                if ($cuenta->is($this->user())) {
                    $validator->errors()->add('cuenta', self::PROPIA);
                } elseif ($cuenta->estaDesactivada()) {
                    $validator->errors()->add('cuenta', self::DESACTIVADA);
                }
            },
        ];
    }
}
