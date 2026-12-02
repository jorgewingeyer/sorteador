<?php

use App\Actions\Participantes\Validators\ParticipanteRowValidator;

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function filaValida(array $cambios = []): array
{
    return [
        'sorteo_id' => 1,
        'dni' => '30111222',
        'full_name' => 'Juana Pérez',
        'phone' => '3624000000',
        'location' => 'Resistencia',
        'province' => 'Chaco',
        'carton_number' => '1001',
        ...$cambios,
    ];
}

it('accepts a valid row', function (array $cambios) {
    expect(ParticipanteRowValidator::execute(filaValida($cambios)))->toBe(['valid' => true, 'errors' => []]);
})->with([
    'completa' => [[]],
    'contacto vacío' => [['phone' => '', 'location' => '', 'province' => null]],
    'largos máximos con acentos' => [['full_name' => str_repeat('ñ', 255), 'dni' => str_repeat('1', 64), 'carton_number' => str_repeat('1', 128)]],
    'cartón cero' => [['carton_number' => '0', 'dni' => '0']],
]);

it('rejects an invalid row naming the column', function (array $cambios, string $error) {
    expect(ParticipanteRowValidator::execute(filaValida($cambios)))->toBe(['valid' => false, 'errors' => [$error]]);
})->with([
    'sin dni' => [['dni' => ''], 'El DNI es obligatorio.'],
    'sin nombre' => [['full_name' => '  '], 'El nombre es obligatorio.'],
    'sin cartón' => [['carton_number' => ''], 'El número de cartón es obligatorio.'],
    'dni largo' => [['dni' => str_repeat('1', 65)], 'El DNI no debe superar los 64 caracteres.'],
    'nombre largo' => [['full_name' => str_repeat('ñ', 256)], 'El nombre no debe superar los 255 caracteres.'],
    'teléfono largo' => [['phone' => str_repeat('1', 65)], 'El teléfono no debe superar los 64 caracteres.'],
    'localidad larga' => [['location' => str_repeat('a', 256)], 'La localidad no debe superar los 255 caracteres.'],
    'provincia larga' => [['province' => str_repeat('a', 256)], 'La provincia no debe superar los 255 caracteres.'],
    'cartón largo' => [['carton_number' => str_repeat('1', 129)], 'El número de cartón no debe superar los 128 caracteres.'],
]);

it('reports every error of the row', function () {
    expect(ParticipanteRowValidator::execute(filaValida(['dni' => '', 'carton_number' => '']))['errors'])->toHaveCount(2);
});
