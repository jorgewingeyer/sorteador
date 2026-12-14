<?php

namespace App\Http\Requests\Instancia;

use App\Actions\Instancia\VerificarTipoYFechaDeVenta;
use App\Enums\TipoInstancia;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * En la final, la fecha de venta es opcional: el día cuyas ventas, además de las de los días con
     * diaria, juegan la final (por ejemplo, el día de la final). Vacía, no hay día adicional.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('tipo') === TipoInstancia::Final->value && blank($this->input('fecha_venta'))) {
            $this->merge(['fecha_venta' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = [
            'nombre' => ['required', 'string', 'max:255'],
            'fecha_ejecucion' => ['required', 'date_format:Y-m-d\TH:i'],
        ];

        $sorteo = $this->sorteoDeLaInstancia();

        if ($sorteo?->esPoceada()) {
            $reglas['tipo'] = ['required', Rule::enum(TipoInstancia::class)];
            $reglas['fecha_venta'] = [
                'bail',
                'nullable',
                'date_format:Y-m-d',
                'required_if:tipo,'.TipoInstancia::Diaria->value,
            ];

            $reglas['fecha_venta'][] = function (string $atributo, mixed $valor, Closure $fallar) use ($sorteo): void {
                $otra = $sorteo->instancias()
                    ->whereDate('fecha_venta', $valor)
                    ->when($this->instanciaEditada(), fn ($query, $instancia) => $query->whereKeyNot($instancia->id))
                    ->first();

                if ($otra !== null) {
                    $fallar(VerificarTipoYFechaDeVenta::mensajeDeFechaOcupada($otra->tipo));
                }
            };
        }

        return $reglas;
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $sorteo = $this->sorteoDeLaInstancia();

                if (! $sorteo?->esPoceada() || $this->input('tipo') !== TipoInstancia::Final->value) {
                    return;
                }

                $otraFinal = $sorteo->instancias()
                    ->where('tipo', TipoInstancia::Final)
                    ->when($this->instanciaEditada(), fn ($query, $instancia) => $query->whereKeyNot($instancia->id))
                    ->exists();

                if ($otraFinal) {
                    $validator->errors()->add('tipo', VerificarTipoYFechaDeVenta::UNA_SOLA_FINAL);
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es requerido.',
            'nombre.max' => 'El nombre no puede tener más de 255 caracteres.',
            'fecha_ejecucion.required' => 'Elige la fecha y la hora de ejecución.',
            'fecha_ejecucion.date_format' => 'La fecha y la hora no son válidas.',
            'tipo.required' => 'Elige si la instancia es diaria o final.',
            'tipo.enum' => 'Elige si la instancia es diaria o final.',
            'fecha_venta.required_if' => 'Indica la fecha de venta de la diaria.',
            'fecha_venta.date_format' => 'La fecha de venta no es válida.',
        ];
    }

    private function instanciaEditada(): ?InstanciaSorteo
    {
        $instancia = $this->route('instancia');

        return $instancia instanceof InstanciaSorteo ? $instancia : null;
    }

    private function sorteoDeLaInstancia(): ?Sorteo
    {
        $sorteo = $this->route('sorteo');

        return $sorteo instanceof Sorteo ? $sorteo : $this->instanciaEditada()?->sorteo;
    }
}
