<?php

use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\SorteoAudit;
use Illuminate\Support\Facades\Storage;

/**
 * Tickets que participan según el archivo, leído desde la especificación del formato (doc/poceada) sin usar
 * el código de la aplicación: ancho fijo, posiciones desde 0. Descarta las líneas vacías, las anuladas (A),
 * las que no cumplen el formato y los tickets que ya aparecieron en una línea válida anterior.
 *
 * @param  array<string, string>  $yaVistos  id_ticket => fecha de venta de los archivos anteriores; se le suman los nuevos
 */
function leerTicketsSegunEspecificacion(string $contenido, array &$yaVistos): void
{
    $camposNumericos = [
        'zona' => [0, 1], 'agencia' => [1, 3], 'subagencia' => [4, 2], 'tarjeta' => [6, 8], 'terminal' => [14, 12],
        'fecha' => [26, 8], 'hora' => [34, 6], 'nro_sorteo' => [40, 5], 'id_transaccion' => [45, 10],
        'id_ticket' => [55, 18], 'importe' => [73, 9], 'cantidad_apuestas' => [82, 2],
        'n1' => [85, 2], 'n2' => [87, 2], 'n3' => [89, 2], 'n4' => [91, 2], 'n5' => [93, 2], 'id_moneda' => [101, 1],
    ];

    foreach (explode("\n", $contenido) as $linea) {
        $linea = str_ends_with($linea, "\r") ? substr($linea, 0, -1) : $linea;

        if (trim($linea) === '' || strlen($linea) < 103 || trim(substr($linea, 103), ' ') !== '') {
            continue;
        }

        $estado = $linea[84];

        if ($estado !== ' ' && $estado !== 'R') {
            continue;
        }

        $campos = [];
        foreach ($camposNumericos as $nombre => [$inicio, $largo]) {
            $campos[$nombre] = substr($linea, $inicio, $largo);
        }

        if (array_filter($campos, fn (string $valor): bool => ! ctype_digit($valor)) !== []) {
            continue;
        }

        [$dia, $mes, $anio] = [(int) substr($campos['fecha'], 0, 2), (int) substr($campos['fecha'], 2, 2), (int) substr($campos['fecha'], 4, 4)];
        [$horas, $minutos, $segundos] = array_map('intval', str_split($campos['hora'], 2));

        if (! checkdate($mes, $dia, $anio) || $horas > 23 || $minutos > 59 || $segundos > 59) {
            continue;
        }

        $yaVistos[$campos['id_ticket']] ??= sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
    }
}

/**
 * Recalcula la lista de un sorteo desde los archivos guardados que registra su auditoría y la compara con
 * lo auditado: tamaño, SHA-256 de la lista y ticket de la posición sorteada. De cada archivo quita los tickets
 * de las fechas que la auditoría registra como descartadas al confirmarlo.
 *
 * @return array<int, string> La lista recalculada, en el orden en que se sorteó
 */
function verificarAuditoriaContraArchivos(SorteoAudit $auditoria): array
{
    $datos = $auditoria->snapshot_data;
    $tickets = [];

    foreach ($datos['importaciones'] as $importacion) {
        $carga = ImportLog::findOrFail($importacion['id']);
        $contenido = Storage::disk('local')->get($carga->archivo);

        expect($contenido)->not->toBeNull()
            ->and(hash('sha256', $contenido))->toBe($importacion['sha256'])
            ->and($importacion['archivo'])->toBe($carga->file_name);

        $anteriores = $tickets;
        leerTicketsSegunEspecificacion($contenido, $tickets);

        foreach (array_diff_key($tickets, $anteriores) as $idTicket => $fecha) {
            if (in_array($fecha, $importacion['fechas_descartadas'] ?? [], true)) {
                unset($tickets[$idTicket]);
            }
        }
    }

    $fechas = $datos['tipo_instancia'] === 'final' ? $datos['fechas_de_venta'] : [$datos['fecha_venta']];
    $ganadoresAnteriores = SorteoAudit::where('instancia_sorteo_id', $auditoria->instancia_sorteo_id)
        ->where('id', '<', $auditoria->id)
        ->pluck('winning_carton_number')
        ->all();

    $lista = array_keys(array_filter($tickets, fn (string $fecha): bool => in_array($fecha, $fechas, true)));
    $lista = array_map('strval', $lista);
    sort($lista, SORT_STRING);
    $lista = array_values(array_diff($lista, $ganadoresAnteriores));

    expect($auditoria->participants_pool_size)->toBe(count($lista))
        ->and($datos['pool_sha256'])->toBe(hash('sha256', implode("\n", $lista)."\n"))
        ->and($lista[$datos['random_index_selected']] ?? null)->toBe($auditoria->winning_carton_number)
        ->and(Ganador::where('instancia_sorteo_id', $auditoria->instancia_sorteo_id)->where('carton_number', $auditoria->winning_carton_number)->exists())->toBeTrue();

    return $lista;
}

/**
 * Número de ticket de 18 cifras.
 */
function ticketDeAuditoria(int $numero): string
{
    return str_pad((string) $numero, 18, '0', STR_PAD_LEFT);
}

/**
 * Línea de la Poceada para la prueba de auditoría.
 *
 * @param  array<string, string>  $otros  Otros campos de lineaPoceada
 */
function lineaDeAuditoria(int $ticket, string $fecha, string $estado = ' ', array $otros = []): string
{
    return lineaPoceada(['id_ticket' => ticketDeAuditoria($ticket), 'fecha' => $fecha, 'estado' => $estado, ...$otros]);
}

beforeEach(function () {
    Storage::fake('local');
});

it('matches every audit with an independent reading of the stored files', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21', [1, 1]);
    $diaria22 = diariaPoceada($sorteo, '2026-12-22', [1, 1]);
    $final = finalPoceada($sorteo, [1, 1]);

    $primerArchivo = archivoPoceada([
        lineaDeAuditoria(107, '21122026'),
        lineaDeAuditoria(103, '21122026'),
        lineaDeAuditoria(105, '21122026'),
        lineaDeAuditoria(104, '21122026', 'R'),
        lineaDeAuditoria(106, '21122026', 'A'),
        lineaDeAuditoria(203, '22122026'),
        lineaDeAuditoria(201, '22122026'),
        lineaDeAuditoria(202, '22122026', 'R'),
        lineaDeAuditoria(301, '23122026'),
        lineaDeAuditoria(302, '23122026', 'R'),
        lineaDeAuditoria(103, '22122026'),
        lineaDeAuditoria(108, '21122026', 'X'),
        lineaDeAuditoria(109, '21122026', ' ', ['agencia' => '0A2']),
        lineaDeAuditoria(110, '32122026'),
        lineaDeAuditoria(111, '21122026', ' ', ['hora' => '256000']),
        lineaDeAuditoria(112, '21122026').'X',
        substr(lineaDeAuditoria(113, '21122026'), 0, 60),
        '',
    ], 'AQP_1.txt');
    $segundoArchivo = archivoPoceada([
        lineaDeAuditoria(102, '21122026'),
        lineaDeAuditoria(101, '21122026', 'R'),
        lineaDeAuditoria(204, '22122026'),
        lineaDeAuditoria(205, '22122026', 'A'),
        lineaDeAuditoria(105, '22122026'),
        lineaDeAuditoria(201, '21122026'),
        lineaDeAuditoria(303, '23122026'),
    ], 'AQP_2.txt', "\n");

    foreach ([$primerArchivo, $segundoArchivo] as $archivo) {
        $carga = ImportarArchivoPoceada::execute($archivo, $sorteo)->refresh();
        expect($carga->status)->toBe(ImportStatus::PorConfirmar);
        ConfirmarImportacionPoceada::execute($carga);
    }

    expect($diaria21->refresh()->tieneListaPoceadaArmada())->toBeTrue()
        ->and($diaria22->refresh()->tieneListaPoceadaArmada())->toBeTrue();

    foreach ([$diaria21, $diaria21, $diaria22, $diaria22] as $diaria) {
        sortear($diaria);
    }

    expect($final->refresh()->tieneListaPoceadaArmada())->toBeTrue();

    sortear($final);
    sortear($final);

    $auditorias = SorteoAudit::orderBy('id')->get();
    $listas = $auditorias->map(fn (SorteoAudit $auditoria): array => verificarAuditoriaContraArchivos($auditoria))->all();

    expect($auditorias)->toHaveCount(6)
        ->and($auditorias->pluck('instancia_sorteo_id')->all())->toBe([$diaria21->id, $diaria21->id, $diaria22->id, $diaria22->id, $final->id, $final->id])
        ->and($listas[0])->toBe(array_map(ticketDeAuditoria(...), [101, 102, 103, 104, 105, 107]))
        ->and($listas[2])->toBe(array_map(ticketDeAuditoria(...), [201, 202, 203, 204]))
        ->and($listas[4])->toBe(array_map(ticketDeAuditoria(...), [101, 102, 103, 104, 105, 107, 201, 202, 203, 204]))
        ->and($auditorias[4]->snapshot_data['fechas_de_venta'])->toBe(['2026-12-21', '2026-12-22'])
        ->and(array_column($auditorias[0]->snapshot_data['importaciones'], 'archivo'))->toBe(['AQP_1.txt', 'AQP_2.txt'])
        ->and(InstanciaSorteo::where('sorteo_id', $sorteo->id)->pluck('estado')->unique()->all())->toBe([InstanciaStatus::Finalizada]);
});

it('matches the audits when the late tickets of a drawn daily were discarded on confirmation', function () {
    $sorteo = sorteoPoceada();
    $diaria21 = diariaPoceada($sorteo, '2026-12-21');
    $diaria22 = diariaPoceada($sorteo, '2026-12-22');
    $final = finalPoceada($sorteo);
    $subir = fn (array $lineas, string $nombre): ImportLog => ImportarArchivoPoceada::execute(archivoPoceada($lineas, $nombre), $sorteo)->refresh();

    ConfirmarImportacionPoceada::execute($subir([lineaDeAuditoria(101, '21122026'), lineaDeAuditoria(102, '21122026')], 'AQP_21.txt'));
    sortear($diaria21);
    ConfirmarImportacionPoceada::execute($subir([lineaDeAuditoria(103, '21122026'), lineaDeAuditoria(201, '22122026')], 'AQP_22.txt'), ['2026-12-21'], true);
    ConfirmarImportacionPoceada::execute($subir([lineaDeAuditoria(103, '22122026')], 'AQP_22_bis.txt'));
    sortear($diaria22);
    sortear($final);

    $listas = SorteoAudit::orderBy('id')->get()->map(fn (SorteoAudit $auditoria): array => verificarAuditoriaContraArchivos($auditoria))->all();

    expect($listas[1])->toBe(array_map(ticketDeAuditoria(...), [103, 201]))
        ->and($listas[2])->toBe(array_map(ticketDeAuditoria(...), [101, 102, 103, 201]));
});
