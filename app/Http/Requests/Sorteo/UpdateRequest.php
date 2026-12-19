<?php

namespace App\Http\Requests\Sorteo;

use App\Enums\DisenoExtracto;
use App\Enums\DisenoPantalla;
use App\Enums\ModalidadSorteo;
use App\Models\Sorteo;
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
            'diseno_extracto' => ['sometimes', Rule::enum(DisenoExtracto::class)],
            ...array_fill_keys(Sorteo::FIRMANTES, ['sometimes', 'nullable', 'string', 'max:100']),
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
            'diseno_extracto.enum' => 'Elige un diseño de la lista.',
            ...array_fill_keys(array_map(fn (string $campo): string => "{$campo}.max", Sorteo::FIRMANTES), 'Hasta 100 caracteres.'),
        ];
    }
}
