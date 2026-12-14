<?php

namespace App\Http\Requests\Sorteo;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarPremiosRequest extends FormRequest
{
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
            'instancias' => ['required', 'array'],
            'instancias.*' => ['integer', 'distinct', Rule::exists('instancias_sorteo', 'id')->where('sorteo_id', $this->route('sorteo')->id)],
            'premios' => ['required', 'array'],
            'premios.*.premio_id' => ['nullable', 'integer', 'exists:premios,id'],
            'premios.*.nombre' => ['required', 'string', 'max:255'],
            'premios.*.cantidad' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'instancias.required' => 'Elige al menos una instancia.',
            'instancias.*.exists' => 'La instancia no pertenece a este sorteo.',
            'premios.required' => 'Agrega al menos un premio.',
            'premios.*.premio_id.exists' => 'El premio no existe.',
            'premios.*.nombre.required' => 'Escribe el nombre del premio.',
            'premios.*.nombre.max' => 'El nombre no puede tener más de 255 caracteres.',
            'premios.*.cantidad.required' => 'Indica la cantidad.',
            'premios.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'premios.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
        ];
    }
}
