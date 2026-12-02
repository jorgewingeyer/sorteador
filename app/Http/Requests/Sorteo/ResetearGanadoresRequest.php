<?php

namespace App\Http\Requests\Sorteo;

use Illuminate\Foundation\Http\FormRequest;

class ResetearGanadoresRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Resetear todos los sorteos exige enviar sorteo_id nulo de forma explícita.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sorteo_id' => ['present', 'nullable', 'integer', 'exists:sorteos,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'sorteo_id.present' => 'Debes indicar qué sorteo resetear.',
            'sorteo_id.integer' => 'El ID del sorteo debe ser un número válido.',
            'sorteo_id.exists' => 'El sorteo seleccionado no existe.',
        ];
    }
}
