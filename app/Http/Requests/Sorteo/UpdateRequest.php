<?php

namespace App\Http\Requests\Sorteo;

use App\Enums\DisenoPantalla;
use App\Enums\ModalidadSorteo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'min:3', 'max:255'],
            'descripcion' => ['nullable', 'string'],
            'diseno' => ['sometimes', 'nullable', Rule::enum(DisenoPantalla::class)],
            'modalidad' => ['sometimes', Rule::enum(ModalidadSorteo::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es requerido',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres',
            'nombre.max' => 'El nombre no puede tener más de 255 caracteres',
            'diseno.enum' => 'Elige un diseño de la lista.',
            'modalidad.enum' => 'Elige una modalidad de la lista.',
        ];
    }
}
