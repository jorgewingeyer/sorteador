<?php

namespace App\Actions\Poceada;

use App\Actions\Action;

/**
 * LeerLineaPoceada
 *
 * Interpreta una línea del archivo de apuestas de la Poceada (ancho fijo, posiciones de la
 * especificación). Es una función pura: no toca la base ni el framework.
 */
abstract class LeerLineaPoceada extends Action
{
    private const LARGO_MINIMO = 103;

    private const POSICION_ESTADO = 84;

    /** @var array<string, array{0: int, 1: int}> nombre => [inicio desde 0, largo] */
    private const CAMPOS_NUMERICOS = [
        'zona' => [0, 1],
        'agencia' => [1, 3],
        'subagencia' => [4, 2],
        'tarjeta' => [6, 8],
        'terminal' => [14, 12],
        'fecha' => [26, 8],
        'hora' => [34, 6],
        'nro_sorteo' => [40, 5],
        'id_transaccion' => [45, 10],
        'id_ticket' => [55, 18],
        'importe' => [73, 9],
        'cantidad_apuestas' => [82, 2],
        'numeros' => [85, 10],
    ];

    /**
     * @return array{tipo: 'vacia'}|array{tipo: 'anulado'}|array{tipo: 'error', codigo: string, motivo: string}|array{tipo: 'ticket', ticket: array{id_ticket: string, fecha_venta: string, vendido_en: string, zona: int, agencia: int, subagencia: int, terminal: string, nro_sorteo: int, id_transaccion: string, importe_centavos: int, cantidad_apuestas: int, estado: ?string}}
     */
    public static function execute(string $linea): array
    {
        if (str_starts_with($linea, "\xEF\xBB\xBF")) {
            $linea = substr($linea, 3);
        }

        $linea = rtrim($linea, "\r\n");

        if (trim($linea) === '') {
            return ['tipo' => 'vacia'];
        }

        $largo = strlen($linea);

        if ($largo < self::LARGO_MINIMO) {
            return self::error('incompleta', 'Línea incompleta: tiene '.$largo.' caracteres y se necesitan '.self::LARGO_MINIMO.'.');
        }

        $estado = $linea[self::POSICION_ESTADO];

        if ($estado === 'A') {
            return ['tipo' => 'anulado'];
        }

        if ($estado !== 'R' && $estado !== ' ') {
            return self::error('estado', 'Estado desconocido: "'.$estado.'".');
        }

        $valores = [];

        foreach (self::CAMPOS_NUMERICOS as $nombre => [$inicio, $longitud]) {
            $valor = substr($linea, $inicio, $longitud);

            if (! ctype_digit($valor)) {
                return self::error('no_numerico', 'El campo '.$nombre.' tiene caracteres que no son dígitos.');
            }

            $valores[$nombre] = $valor;
        }

        $fecha = $valores['fecha'];
        $dia = (int) substr($fecha, 0, 2);
        $mes = (int) substr($fecha, 2, 2);
        $anio = (int) substr($fecha, 4, 4);

        if (! checkdate($mes, $dia, $anio)) {
            return self::error('fecha', 'Fecha de venta inválida: '.$fecha.'.');
        }

        $hora = $valores['hora'];
        $horas = (int) substr($hora, 0, 2);
        $minutos = (int) substr($hora, 2, 2);
        $segundos = (int) substr($hora, 4, 2);

        if ($horas > 23 || $minutos > 59 || $segundos > 59) {
            return self::error('hora', 'Hora de venta inválida: '.$hora.'.');
        }

        $fechaVenta = sprintf('%04d-%02d-%02d', $anio, $mes, $dia);

        return [
            'tipo' => 'ticket',
            'ticket' => [
                'id_ticket' => $valores['id_ticket'],
                'fecha_venta' => $fechaVenta,
                'vendido_en' => sprintf('%s %02d:%02d:%02d', $fechaVenta, $horas, $minutos, $segundos),
                'zona' => (int) $valores['zona'],
                'agencia' => (int) $valores['agencia'],
                'subagencia' => (int) $valores['subagencia'],
                'terminal' => $valores['terminal'],
                'nro_sorteo' => (int) $valores['nro_sorteo'],
                'id_transaccion' => $valores['id_transaccion'],
                'importe_centavos' => (int) $valores['importe'],
                'cantidad_apuestas' => (int) $valores['cantidad_apuestas'],
                'estado' => $estado === 'R' ? 'R' : null,
            ],
        ];
    }

    /**
     * @return array{tipo: 'error', codigo: string, motivo: string}
     */
    private static function error(string $codigo, string $motivo): array
    {
        return ['tipo' => 'error', 'codigo' => $codigo, 'motivo' => $motivo];
    }
}
