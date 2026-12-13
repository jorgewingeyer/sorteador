<?php

namespace App\Actions\Poceada;

use App\Actions\Action;

/**
 * LeerLineaPoceada
 *
 * Interpreta una línea del archivo de apuestas de la Poceada (ancho fijo, posiciones de la
 * especificación). Es una función pura: no toca la base ni el framework.
 *
 * El registro ocupa 103 caracteres; después solo se aceptan espacios de relleno, hasta LARGO_MAXIMO
 * caracteres en total. Nada de la línea se descarta en silencio: un \r dentro de la línea (archivo con
 * fin de línea solo \r) o un texto después del registro son errores de la línea.
 */
abstract class LeerLineaPoceada extends Action
{
    private const LARGO_DEL_REGISTRO = 103;

    /** Largo máximo de una línea, sin el fin de línea: el registro y sus espacios de relleno. */
    public const LARGO_MAXIMO = 1024;

    /**
     * Bytes que ocupa a lo sumo una línea válida tal como se lee del archivo: el largo máximo, la marca
     * BOM de UTF-8 y el fin de línea \r\n. Quien lee el archivo puede guardar solo los primeros
     * BYTES_MAXIMOS_POR_LINEA + 1 bytes de cada línea: con eso ya se sabe que una más larga es un error.
     */
    public const BYTES_MAXIMOS_POR_LINEA = self::LARGO_MAXIMO + 3 + 2;

    private const POSICION_ESTADO = 84;

    private const FIN_DE_LINEA_INVALIDO = 'Fin de línea inválido: hay un retorno de carro (\r) dentro de la línea. Cada ticket va en su propia línea, terminada en \r\n o \n.';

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
        'id_moneda' => [101, 1],
    ];

    /**
     * @return array{tipo: 'vacia'}|array{tipo: 'anulado'}|array{tipo: 'error', codigo: string, motivo: string}|array{tipo: 'ticket', ticket: array{id_ticket: string, fecha_venta: string, vendido_en: string, zona: int, agencia: int, subagencia: int, terminal: string, nro_sorteo: int, id_transaccion: string, importe_centavos: int, cantidad_apuestas: int, estado: ?string}}
     */
    public static function execute(string $linea): array
    {
        if (strlen($linea) > self::BYTES_MAXIMOS_POR_LINEA) {
            return str_contains(rtrim($linea, "\r\n"), "\r")
                ? self::error('fin_de_linea', self::FIN_DE_LINEA_INVALIDO)
                : self::demasiadoLarga();
        }

        if (str_starts_with($linea, "\xEF\xBB\xBF")) {
            $linea = substr($linea, 3);
        }

        $linea = rtrim($linea, "\r\n");

        if (trim($linea) === '') {
            return ['tipo' => 'vacia'];
        }

        if (str_contains($linea, "\r")) {
            return self::error('fin_de_linea', self::FIN_DE_LINEA_INVALIDO);
        }

        $largo = strlen($linea);

        if ($largo > self::LARGO_MAXIMO) {
            return self::demasiadoLarga();
        }

        if ($largo < self::LARGO_DEL_REGISTRO) {
            return self::error('incompleta', 'Línea incompleta: tiene '.$largo.' caracteres y se necesitan '.self::LARGO_DEL_REGISTRO.'.');
        }

        if (rtrim(substr($linea, self::LARGO_DEL_REGISTRO), ' ') !== '') {
            return self::error('longitud', 'Línea más larga que el registro: tiene '.$largo.' caracteres y después del carácter '.self::LARGO_DEL_REGISTRO.' solo puede haber espacios.');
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
    private static function demasiadoLarga(): array
    {
        return self::error('longitud', 'Línea demasiado larga: tiene más de '.self::LARGO_MAXIMO.' caracteres.');
    }

    /**
     * @return array{tipo: 'error', codigo: string, motivo: string}
     */
    private static function error(string $codigo, string $motivo): array
    {
        return ['tipo' => 'error', 'codigo' => $codigo, 'motivo' => $motivo];
    }
}
