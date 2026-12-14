<?php

namespace App\Http\Requests\Sorteo;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ToggleVisibilityRequest extends FormRequest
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
            'is_hidden' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_hidden.required' => 'La visibilidad es requerida.',
            'is_hidden.boolean' => 'La visibilidad debe ser verdadero o falso.',
        ];
    }
}
