<?php

namespace App\Http\Requests\Sorteo;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IniciarSorteoRequest extends FormRequest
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
            'instancia_sorteo_id' => ['required', 'integer', 'exists:instancias_sorteo,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'instancia_sorteo_id.required' => 'Debe especificar una instancia de sorteo válida.',
            'instancia_sorteo_id.integer' => 'Debe especificar una instancia de sorteo válida.',
            'instancia_sorteo_id.exists' => 'La instancia de sorteo no existe.',
        ];
    }
}
