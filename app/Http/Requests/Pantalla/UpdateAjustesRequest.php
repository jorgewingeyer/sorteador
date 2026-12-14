<?php

namespace App\Http\Requests\Pantalla;

use App\Enums\DisenoPantalla;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAjustesRequest extends FormRequest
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
            'diseno' => ['required', Rule::enum(DisenoPantalla::class)],
            'sonido' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'diseno.required' => 'Elige un diseño de la lista.',
            'diseno.enum' => 'Elige un diseño de la lista.',
            'sonido.required' => 'Indica si la pantalla tiene sonido.',
            'sonido.boolean' => 'Indica si la pantalla tiene sonido.',
        ];
    }
}
