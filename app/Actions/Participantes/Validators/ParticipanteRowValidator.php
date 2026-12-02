<?php

namespace App\Actions\Participantes\Validators;

use App\Actions\Action;

/**
 * ParticipanteRowValidator
 *
 * Validates a mapped participante payload. Se ejecuta una vez por fila del padrón: usa
 * comprobaciones directas porque crear un Validator por fila era casi todo el tiempo del import.
 */
abstract class ParticipanteRowValidator extends Action
{
    /** @var array<string, array{label: string, max: int, required: bool}> */
    private const COLUMNS = [
        'dni' => ['label' => 'El DNI', 'max' => 64, 'required' => true],
        'full_name' => ['label' => 'El nombre', 'max' => 255, 'required' => true],
        'phone' => ['label' => 'El teléfono', 'max' => 64, 'required' => false],
        'location' => ['label' => 'La localidad', 'max' => 255, 'required' => false],
        'province' => ['label' => 'La provincia', 'max' => 255, 'required' => false],
        'carton_number' => ['label' => 'El número de cartón', 'max' => 128, 'required' => true],
    ];

    /**
     * @param  array<string,mixed>  $data
     * @return array{valid:bool,errors:array<int,string>}
     */
    public static function execute(array $data): array
    {
        $errors = [];

        foreach (self::COLUMNS as $column => $rule) {
            $value = (string) ($data[$column] ?? '');

            if ($rule['required'] && trim($value) === '') {
                $errors[] = "{$rule['label']} es obligatorio.";
            }

            if (mb_strlen($value) > $rule['max']) {
                $errors[] = "{$rule['label']} no debe superar los {$rule['max']} caracteres.";
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors];
    }
}
