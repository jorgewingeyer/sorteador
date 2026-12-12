<?php

use App\Enums\ModalidadSorteo;
use App\Models\Sorteo;
use Illuminate\Http\UploadedFile;

/**
 * Línea sintética de 112 caracteres (103 de datos más 9 espacios de relleno).
 *
 * @param  array<string, string>  $campos  Reemplazos por nombre de campo
 */
function lineaPoceada(array $campos = []): string
{
    $valores = array_merge([
        'zona' => '1',
        'agencia' => '002',
        'subagencia' => '04',
        'tarjeta' => '00001234',
        'terminal' => '000010141072',
        'fecha' => '21122026',
        'hora' => '101500',
        'nro_sorteo' => '02400',
        'id_transaccion' => '0000000001',
        'id_ticket' => '000000000000000001',
        'importe' => '000150000',
        'cantidad' => '01',
        'estado' => ' ',
        'numeros' => '0102030405',
        'filler' => '000000',
        'moneda' => '1',
        'captura' => 'T',
    ], $campos);

    return implode('', $valores).str_repeat(' ', 9);
}

/**
 * Escribe un archivo temporal con las líneas dadas.
 *
 * @param  array<int, string>  $lineas
 */
function archivoPoceada(array $lineas, string $nombre = 'AQP.txt', string $fin = "\r\n"): UploadedFile
{
    $ruta = tempnam(sys_get_temp_dir(), 'poceada');
    file_put_contents($ruta, $lineas === [] ? '' : implode($fin, $lineas).$fin);

    return new UploadedFile($ruta, $nombre, 'text/plain', null, true);
}

/**
 * Sorteo activo de modalidad Poceada, sin instancias.
 */
function sorteoPoceada(): Sorteo
{
    return Sorteo::create([
        'nombre' => 'Poceada Test',
        'instancias_por_sorteo' => 1,
        'is_active' => true,
        'modalidad' => ModalidadSorteo::Poceada,
    ]);
}
