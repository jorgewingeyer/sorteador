<?php

namespace App\Http\Requests\EntregaPremio;

use App\Models\Ganador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Quien tiene el ticket físico retira el premio: se exige saber quién es.
     */
    private function esGanadorDeTicket(): bool
    {
        $ganadorId = $this->input('ganador_id');

        return is_scalar($ganadorId)
            && Ganador::query()->whereKey($ganadorId)->whereNotNull('ticket_poceada_id')->exists();
    }

    public function rules(): array
    {
        $requeridoPorTicket = Rule::requiredIf(fn (): bool => $this->esGanadorDeTicket());

        return [
            'ganador_id' => ['required', 'exists:ganadores,id'],
            'dni_receptor' => [$requeridoPorTicket, 'nullable', 'string', 'max:64'],
            'nombre_receptor' => [$requeridoPorTicket, 'nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'foto_evidencia' => ['nullable', 'image', 'max:10240'], // Max 10MB
        ];
    }

    public function messages(): array
    {
        return [
            'ganador_id.required' => 'El ID del ganador es obligatorio.',
            'ganador_id.exists' => 'El ganador seleccionado no existe.',
            'dni_receptor.required' => 'Ingresa el DNI de quien recibe el premio.',
            'nombre_receptor.required' => 'Ingresa el nombre de quien recibe el premio.',
            'foto_evidencia.image' => 'El archivo debe ser una imagen.',
            'foto_evidencia.max' => 'La imagen no debe pesar más de 10MB.',
        ];
    }
}
