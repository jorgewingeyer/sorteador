<?php

namespace App\Http\Requests\Sorteo;

use App\Enums\DisenoPantalla;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'min:3', 'max:255'],
            'descripcion' => ['nullable', 'string'],
            'diseno' => ['sometimes', 'nullable', Rule::enum(DisenoPantalla::class)],
            'instancias' => ['array'],
            'instancias.*.nombre' => ['required', 'string', 'max:255'],
            'instancias.*.fecha_ejecucion' => ['required', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es requerido',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres',
            'nombre.max' => 'El nombre no puede tener más de 255 caracteres',
            'diseno.enum' => 'Elige un diseño de la lista.',
            'instancias.*.nombre.required' => 'El nombre es requerido.',
            'instancias.*.nombre.max' => 'El nombre no puede tener más de 255 caracteres.',
            'instancias.*.fecha_ejecucion.required' => 'Elige la fecha y la hora de ejecución.',
            'instancias.*.fecha_ejecucion.date_format' => 'La fecha y la hora no son válidas.',
        ];
    }
}
