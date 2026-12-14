<?php

use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\TicketPoceada;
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
 * Archivo subido de prueba con las líneas dadas. Vive en un temporal que PHP borra solo al liberarlo.
 *
 * @param  array<int, string>  $lineas
 */
function archivoPoceada(array $lineas, string $nombre = 'AQP.txt', string $fin = "\r\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, $lineas === [] ? '' : implode($fin, $lineas).$fin);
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

/**
 * Crea una carga del sorteo con sus tickets, sin pasar por el archivo. Una carga completa queda confirmada ahora.
 *
 * @param  array<string, array<int, string>>  $ticketsPorFecha  Identificadores de ticket por fecha de venta (Y-m-d)
 */
function cargaPoceada(Sorteo $sorteo, array $ticketsPorFecha, ImportStatus $estado = ImportStatus::Completada): ImportLog
{
    $total = array_sum(array_map('count', $ticketsPorFecha));

    $carga = ImportLog::create([
        'sorteo_id' => $sorteo->id,
        'file_name' => 'AQP.txt',
        'total_rows' => $total,
        'imported_rows' => $total,
        'status' => $estado,
        'confirmada_en' => $estado === ImportStatus::Completada ? now() : null,
    ]);

    $linea = 0;
    foreach ($ticketsPorFecha as $fecha => $identificadores) {
        foreach ($identificadores as $idTicket) {
            $linea++;
            TicketPoceada::create([
                'sorteo_id' => $sorteo->id,
                'import_log_id' => $carga->id,
                'id_ticket' => $idTicket,
                'fecha_venta' => $fecha,
                'vendido_en' => $fecha.' 10:00:00',
                'zona' => 1,
                'agencia' => 2,
                'subagencia' => 4,
                'terminal' => '000000000001',
                'nro_sorteo' => 2393,
                'id_transaccion' => str_pad((string) $linea, 10, '0', STR_PAD_LEFT),
                'importe_centavos' => 150000,
                'cantidad_apuestas' => 1,
                'estado' => null,
                'linea' => $linea,
            ]);
        }
    }

    return $carga;
}

/**
 * Instancia pendiente con un premio por cada cantidad dada.
 *
 * @param  array<int, int>  $cantidades  Cantidad de cada premio, por posición
 */
function instanciaPoceadaConPremios(Sorteo $sorteo, TipoInstancia $tipo, ?string $fechaVenta, string $nombre, array $cantidades): InstanciaSorteo
{
    $instancia = InstanciaSorteo::create([
        'sorteo_id' => $sorteo->id,
        'nombre' => $nombre,
        'fecha_ejecucion' => now(),
        'estado' => InstanciaStatus::Pendiente,
        'tipo' => $tipo,
        'fecha_venta' => $fechaVenta,
    ]);

    foreach ($cantidades as $indice => $cantidad) {
        PremioInstancia::create([
            'instancia_sorteo_id' => $instancia->id,
            'premio_id' => Premio::create(['nombre' => 'Premio '.($indice + 1)])->id,
            'posicion' => $indice + 1,
            'cantidad' => $cantidad,
        ]);
    }

    return $instancia;
}

/**
 * Instancia diaria pendiente de la fecha de venta dada.
 *
 * @param  array<int, int>  $cantidades  Cantidad de cada premio, por posición
 */
function diariaPoceada(Sorteo $sorteo, string $fechaVenta, array $cantidades = [1]): InstanciaSorteo
{
    return instanciaPoceadaConPremios($sorteo, TipoInstancia::Diaria, $fechaVenta, "Sorteo diario {$fechaVenta}", $cantidades);
}

/**
 * Instancia final pendiente, sin fecha de venta.
 *
 * @param  array<int, int>  $cantidades  Cantidad de cada premio, por posición
 */
function finalPoceada(Sorteo $sorteo, array $cantidades = [1]): InstanciaSorteo
{
    return instanciaPoceadaConPremios($sorteo, TipoInstancia::Final, null, 'Sorteo final', $cantidades);
}

/**
 * Ganador por ticket (sin inscripto) de una diaria con un ticket vendido, atribuido al usuario dado.
 */
function ganadorPoceada(?int $userId = null): Ganador
{
    $sorteo = sorteoPoceada();
    cargaPoceada($sorteo, ['2026-12-21' => ['000000000000000777']]);
    $diaria = diariaPoceada($sorteo, '2026-12-21');
    $ticket = TicketPoceada::sole();

    return Ganador::create([
        'instancia_sorteo_id' => $diaria->id,
        'carton_number' => $ticket->id_ticket,
        'premio_instancia_id' => $diaria->premiosInstancia()->sole()->id,
        'winning_position' => 1,
        'ticket_poceada_id' => $ticket->id,
        'user_id' => $userId,
    ]);
}
