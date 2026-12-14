<?php

namespace App\Http\Requests\Sorteo;

use App\Models\Sorteo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResetearGanadoresRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Se resetea un sorteo por vez, con confirmación escrita: hay que escribir el nombre exacto del sorteo
     * (sin contar espacios al principio ni al final) y el motivo, que queda registrado.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sorteo_id' => ['required', 'integer', 'exists:sorteos,id'],
            'confirmacion' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $nombre = Sorteo::query()->whereKey($this->integer('sorteo_id'))->value('nombre');

                    if ($nombre !== null && trim((string) $value) !== trim($nombre)) {
                        $fail('Para confirmar, escribe el nombre exacto del sorteo.');
                    }
                },
            ],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sorteo_id.required' => 'Elige qué sorteo resetear.',
            'sorteo_id.integer' => 'El ID del sorteo debe ser un número válido.',
            'sorteo_id.exists' => 'El sorteo seleccionado no existe.',
            'confirmacion.required' => 'Para confirmar, escribe el nombre exacto del sorteo.',
            'motivo.required' => 'Indica el motivo del reseteo: queda registrado.',
            'motivo.min' => 'El motivo debe tener al menos 5 caracteres.',
            'motivo.max' => 'El motivo no puede superar los 500 caracteres.',
        ];
    }
}
