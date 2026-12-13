<?php

use App\Actions\Poceada\LeerLineaPoceada;

it('builds 112 character lines', fn () => expect(strlen(lineaPoceada()))->toBe(112));

it('reads every field of a valid line keeping leading zeros', function () {
    $resultado = LeerLineaPoceada::execute(lineaPoceada(['id_ticket' => '004423621070130012']));

    expect($resultado['tipo'])->toBe('ticket')
        ->and($resultado['ticket'])->toMatchArray([
            'id_ticket' => '004423621070130012', 'fecha_venta' => '2026-12-21', 'vendido_en' => '2026-12-21 10:15:00',
            'zona' => 1, 'agencia' => 2, 'subagencia' => 4, 'terminal' => '000010141072', 'nro_sorteo' => 2400,
            'id_transaccion' => '0000000001', 'importe_centavos' => 150000, 'cantidad_apuestas' => 1, 'estado' => null,
        ]);
});

it('accepts reprinted tickets', fn () => expect(LeerLineaPoceada::execute(lineaPoceada(['estado' => 'R']))['ticket']['estado'])->toBe('R'));

it('marks annulled tickets', fn () => expect(LeerLineaPoceada::execute(lineaPoceada(['estado' => 'A'])))->toBe(['tipo' => 'anulado']));

it('strips CRLF, LF and a UTF-8 BOM', function () {
    expect(LeerLineaPoceada::execute("\xEF\xBB\xBF".lineaPoceada()."\r\n")['tipo'])->toBe('ticket')
        ->and(LeerLineaPoceada::execute(lineaPoceada()."\n")['tipo'])->toBe('ticket');
});

it('ignores blank lines', function () {
    expect(LeerLineaPoceada::execute("   \r\n"))->toBe(['tipo' => 'vacia'])
        ->and(LeerLineaPoceada::execute(''))->toBe(['tipo' => 'vacia']);
});

it('accepts spaces after position 103', function () {
    expect(LeerLineaPoceada::execute(substr(lineaPoceada(), 0, 103))['tipo'])->toBe('ticket')
        ->and(LeerLineaPoceada::execute(substr(lineaPoceada(), 0, 103).str_repeat(' ', 900)."\r\n")['tipo'])->toBe('ticket');
});

it('reads the currency code as digits', function () {
    expect(LeerLineaPoceada::execute(lineaPoceada(['moneda' => '7']))['tipo'])->toBe('ticket');
});

it('reports malformed lines', function (string $linea, string $codigo, string $motivo) {
    expect(LeerLineaPoceada::execute($linea))->toBe(['tipo' => 'error', 'codigo' => $codigo, 'motivo' => $motivo]);
})->with([
    'short' => [fn () => substr(lineaPoceada(), 0, 102), 'incompleta', 'Línea incompleta: tiene 102 caracteres y se necesitan 103.'],
    'unknown state' => [fn () => lineaPoceada(['estado' => 'X']), 'estado', 'Estado desconocido: "X".'],
    'letter in ticket' => [fn () => lineaPoceada(['id_ticket' => '00000000000000000A']), 'no_numerico', 'El campo id_ticket tiene caracteres que no son dígitos.'],
    'blank amount' => [fn () => lineaPoceada(['importe' => '    1500 ']), 'no_numerico', 'El campo importe tiene caracteres que no son dígitos.'],
    'letter in numbers' => [fn () => lineaPoceada(['numeros' => '01020X0405']), 'no_numerico', 'El campo numeros tiene caracteres que no son dígitos.'],
    'bad date' => [fn () => lineaPoceada(['fecha' => '31022026']), 'fecha', 'Fecha de venta inválida: 31022026.'],
    'bad hour' => [fn () => lineaPoceada(['hora' => '240000']), 'hora', 'Hora de venta inválida: 240000.'],
    'bad minutes' => [fn () => lineaPoceada(['hora' => '106000']), 'hora', 'Hora de venta inválida: 106000.'],
    'bad seconds' => [fn () => lineaPoceada(['hora' => '101560']), 'hora', 'Hora de venta inválida: 101560.'],
    'letter in currency' => [fn () => lineaPoceada(['moneda' => 'X']), 'no_numerico', 'El campo id_moneda tiene caracteres que no son dígitos.'],
    'blank currency' => [fn () => lineaPoceada(['moneda' => ' ']), 'no_numerico', 'El campo id_moneda tiene caracteres que no son dígitos.'],
    'text after position 103' => [fn () => substr(lineaPoceada(), 0, 103).'XYZ', 'longitud', 'Línea más larga que el registro: tiene 106 caracteres y después del carácter 103 solo puede haber espacios.'],
    'text after the padding' => [fn () => lineaPoceada().'9', 'longitud', 'Línea más larga que el registro: tiene 113 caracteres y después del carácter 103 solo puede haber espacios.'],
    'longer than the maximum' => [fn () => lineaPoceada().str_repeat(' ', 1000), 'longitud', 'Línea demasiado larga: tiene más de 1024 caracteres.'],
    'carriage return inside' => [fn () => lineaPoceada()."\r".lineaPoceada(['id_ticket' => '000000000000000002'])."\r", 'fin_de_linea', 'Fin de línea inválido: hay un retorno de carro (\\r) dentro de la línea. Cada ticket va en su propia línea, terminada en \\r\\n o \\n.'],
    'carriage returns in a long line' => [fn () => implode("\r", array_fill(0, 20, lineaPoceada())), 'fin_de_linea', 'Fin de línea inválido: hay un retorno de carro (\\r) dentro de la línea. Cada ticket va en su propia línea, terminada en \\r\\n o \\n.'],
]);
