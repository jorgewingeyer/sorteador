<?php

namespace App\Http\Requests\Instancia;

use Illuminate\Foundation\Http\FormRequest;

class SaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'fecha_ejecucion' => ['required', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es requerido.',
            'nombre.max' => 'El nombre no puede tener más de 255 caracteres.',
            'fecha_ejecucion.required' => 'Elige la fecha y la hora de ejecución.',
            'fecha_ejecucion.date_format' => 'La fecha y la hora no son válidas.',
        ];
    }
}
