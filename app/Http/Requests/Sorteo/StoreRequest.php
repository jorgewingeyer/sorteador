<?php

namespace App\Http\Requests\Sorteo;

use App\Actions\Instancia\VerificarTipoYFechaDeVenta;
use App\Enums\DisenoPantalla;
use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $instancias = $this->input('instancias');

        if (! is_array($instancias)) {
            return;
        }

        foreach ($instancias as $indice => $instancia) {
            if (is_array($instancia) && ($instancia['tipo'] ?? null) === TipoInstancia::Final->value) {
                $instancias[$indice]['fecha_venta'] = null;
            }
        }

        $this->merge(['instancias' => $instancias]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = [
            'nombre' => ['required', 'string', 'min:3', 'max:255'],
            'descripcion' => ['nullable', 'string'],
            'diseno' => ['sometimes', 'nullable', Rule::enum(DisenoPantalla::class)],
            'modalidad' => ['sometimes', Rule::enum(ModalidadSorteo::class)],
            'instancias' => ['array'],
            'instancias.*.nombre' => ['required', 'string', 'max:255'],
            'instancias.*.fecha_ejecucion' => ['required', 'date_format:Y-m-d\TH:i'],
        ];

        if ($this->esPoceada()) {
            $reglas['instancias.*.tipo'] = ['required', Rule::enum(TipoInstancia::class)];
            $reglas['instancias.*.fecha_venta'] = ['bail', 'nullable', 'date_format:Y-m-d', 'required_if:instancias.*.tipo,diaria', 'distinct'];
        }

        return $reglas;
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->esPoceada()) {
                    return;
                }

                $finales = collect($this->input('instancias', []))
                    ->filter(fn ($instancia) => is_array($instancia) && ($instancia['tipo'] ?? null) === TipoInstancia::Final->value);

                if ($finales->count() > 1) {
                    $validator->errors()->add('instancias', VerificarTipoYFechaDeVenta::UNA_SOLA_FINAL);
                }
            },
        ];
    }

    private function esPoceada(): bool
    {
        return $this->input('modalidad') === ModalidadSorteo::Poceada->value;
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es requerido',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres',
            'nombre.max' => 'El nombre no puede tener más de 255 caracteres',
            'diseno.enum' => 'Elige un diseño de la lista.',
            'modalidad.enum' => 'Elige una modalidad de la lista.',
            'instancias.*.tipo.required' => 'Elige si la instancia es diaria o final.',
            'instancias.*.tipo.enum' => 'Elige si la instancia es diaria o final.',
            'instancias.*.fecha_venta.required_if' => 'Indica la fecha de venta de la diaria.',
            'instancias.*.fecha_venta.date_format' => 'La fecha de venta no es válida.',
            'instancias.*.fecha_venta.distinct' => VerificarTipoYFechaDeVenta::FECHA_REPETIDA,
            'instancias.*.nombre.required' => 'El nombre es requerido.',
            'instancias.*.nombre.max' => 'El nombre no puede tener más de 255 caracteres.',
            'instancias.*.fecha_ejecucion.required' => 'Elige la fecha y la hora de ejecución.',
            'instancias.*.fecha_ejecucion.date_format' => 'La fecha y la hora no son válidas.',
        ];
    }
}
