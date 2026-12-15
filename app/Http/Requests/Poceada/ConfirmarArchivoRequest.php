<?php

namespace App\Http\Requests\Poceada;

use App\Models\ImportLog;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmarArchivoRequest extends FormRequest
{
    /** Los tickets de diarias ya sorteadas juegan solo la final. */
    public const SUMAR_A_LA_FINAL = 'final';

    /** Los tickets de diarias ya sorteadas se descartan. */
    public const DESCARTAR = 'descartar';

    /**
     * Una carga que no es de Poceada no existe para esta ruta: 404 antes de validar.
     */
    public function authorize(): bool
    {
        $importLog = $this->route('importLog');

        abort_unless($importLog instanceof ImportLog && $importLog->sorteo?->esPoceada(), 404);

        return true;
    }

    /**
     * `diarias_sorteadas`: las fechas de venta del archivo que el panel mostró con la diaria ya sorteada. Si hay
     * alguna, `tickets_de_diarias_sorteadas` dice qué hacer con sus tickets.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'diarias_sorteadas' => ['present', 'array'],
            'diarias_sorteadas.*' => ['date_format:Y-m-d'],
            'tickets_de_diarias_sorteadas' => ['required_with:diarias_sorteadas', 'nullable', 'in:'.self::SUMAR_A_LA_FINAL.','.self::DESCARTAR],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'diarias_sorteadas.present' => 'Falta indicar qué diarias del archivo se vieron ya sorteadas: vuelve a abrir la confirmación.',
            'diarias_sorteadas.array' => 'Falta indicar qué diarias del archivo se vieron ya sorteadas: vuelve a abrir la confirmación.',
            'diarias_sorteadas.*.date_format' => 'Una de las fechas de venta no es válida.',
            'tickets_de_diarias_sorteadas.required_with' => 'Elige qué hacer con los tickets de diarias ya sorteadas: sumarlos solo a la final o descartarlos.',
            'tickets_de_diarias_sorteadas.in' => 'Elige qué hacer con los tickets de diarias ya sorteadas: sumarlos solo a la final o descartarlos.',
        ];
    }

    /**
     * @return list<string>
     */
    public function diariasSorteadas(): array
    {
        return array_values($this->validated('diarias_sorteadas', []));
    }

    public function descartarTicketsDeDiariasSorteadas(): bool
    {
        return $this->validated('tickets_de_diarias_sorteadas') === self::DESCARTAR;
    }
}
