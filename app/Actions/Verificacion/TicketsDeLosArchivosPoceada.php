<?php

namespace App\Actions\Verificacion;

use App\Actions\Action;
use App\Actions\Poceada\ImportarArchivoPoceada;
use App\Actions\Poceada\LeerLineaPoceada;
use App\Enums\ImportStatus;
use App\Models\ImportLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * TicketsDeLosArchivosPoceada
 *
 * Vuelve a calcular, desde los archivos .txt guardados y sin consultar tickets_poceada, qué tickets incorporó
 * cada carga de Poceada de un sorteo. Repite lo que hace la carga (ProcesarBloquePoceada): lee cada línea con
 * LeerLineaPoceada, descarta las vacías, las anuladas (A) y las erróneas, y aparta los tickets repetidos, tanto
 * dentro del archivo (vale la primera línea) como los que ya estaban cargados en el sorteo. Si al confirmar la
 * carga se descartaron los tickets de diarias ya sorteadas, quita los de esas fechas (`fechas_descartadas`):
 * se borraron al confirmar, antes de que se pudiera subir otro archivo, así que tampoco cuentan como cargados.
 *
 * Las cargas se procesan de a una, en orden de id: no se puede subir un archivo mientras otro está en proceso o
 * sin confirmar. Un ticket ya estaba cargado si lo incorporó una carga anterior que no falló y que no se había
 * descartado antes de subirse esta. Una carga fallida no deja tickets.
 *
 * Los tickets se identifican por su número como entero: el campo tiene siempre 18 dígitos, así que el entero y
 * el texto con ceros a la izquierda se corresponden uno a uno y ordenan igual.
 */
abstract class TicketsDeLosArchivosPoceada extends Action
{
    /**
     * Devuelve, por id de carga y hasta $hastaCargaId, el control de su archivo (null si no hizo falta leerlo),
     * sus tickets por fecha de venta (Y-m-d) y, si no se pudieron calcular, el motivo. Una carga descartada se
     * lee solo si se necesita o si pesó en otra carga (influyeEnOtrasCargas).
     *
     * @param  array<int, int>  $necesarias  Cargas cuyos tickets se necesitan aunque estén descartadas (las que citan las auditorías)
     * @return array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>
     */
    public static function execute(int $sorteoId, int $hastaCargaId, array $necesarias = []): array
    {
        $cargas = ImportLog::query()
            ->where('sorteo_id', $sorteoId)
            ->where('id', '<=', $hastaCargaId)
            ->orderBy('id')
            ->get(['id', 'sorteo_id', 'status', 'archivo', 'sha256', 'created_at', 'descartada_en', 'fechas_descartadas']);

        $resultado = [];
        $presentes = [];
        $descartadasPresentes = [];
        $incierto = null;

        foreach ($cargas as $carga) {
            foreach ($descartadasPresentes as $descartadaId => $descartadaEn) {
                if ($descartadaEn < $carga->created_at) {
                    self::quitar($presentes, $resultado[$descartadaId]['tickets'] ?? [], $descartadaId);
                    unset($descartadasPresentes[$descartadaId]);
                }
            }

            $hayQueLeerla = $carga->status !== ImportStatus::Fallida
                && (in_array($carga->id, $necesarias, true) || self::influyeEnOtrasCargas($carga, $cargas));

            if (! $hayQueLeerla) {
                $resultado[$carga->id] = ['archivo' => null, 'tickets' => [], 'motivo' => null];

                continue;
            }

            $archivo = self::controlarArchivo($carga);

            if ($archivo['resultado'] !== VerificarAuditoria::OK) {
                if (self::influyeEnOtrasCargas($carga, $cargas)) {
                    $incierto ??= $archivo['detalle'];
                }

                $resultado[$carga->id] = ['archivo' => $archivo, 'tickets' => null, 'motivo' => $archivo['detalle']];

                continue;
            }

            if ($incierto !== null) {
                $resultado[$carga->id] = ['archivo' => $archivo, 'tickets' => null, 'motivo' => 'No se puede aplicar la regla de repetidos: '.$incierto];

                continue;
            }

            $resultado[$carga->id] = ['archivo' => $archivo, 'tickets' => self::leerTickets($carga, $presentes), 'motivo' => null];

            if ($carga->status === ImportStatus::Descartada && $carga->descartada_en !== null) {
                $descartadasPresentes[$carga->id] = $carga->descartada_en;
            }
        }

        return $resultado;
    }

    /**
     * Si los tickets de la carga pesan en otras cargas del sorteo: una carga vigente siempre; una descartada, si
     * otra carga posterior se subió antes de su descarte (la regla de repetidos apartó los tickets que ya estaban
     * en ella); una fallida nunca, porque al fallar se borraron sus tickets y no podía haber otra en proceso.
     *
     * @param  Collection<int, ImportLog>  $cargasDelSorteo
     */
    public static function influyeEnOtrasCargas(ImportLog $carga, Collection $cargasDelSorteo): bool
    {
        if ($carga->status === ImportStatus::Fallida) {
            return false;
        }

        if ($carga->status !== ImportStatus::Descartada || $carga->descartada_en === null) {
            return true;
        }

        return $cargasDelSorteo->contains(
            fn (ImportLog $otra): bool => $otra->id > $carga->id
                && $otra->status !== ImportStatus::Fallida
                && $otra->created_at <= $carga->descartada_en
        );
    }

    /**
     * Comprueba que el archivo de la carga esté en el disco local y que su SHA-256 sea el registrado.
     *
     * @return array{resultado: string, detalle: string}
     */
    public static function controlarArchivo(ImportLog $carga): array
    {
        if ($carga->archivo === null) {
            return self::control(VerificarAuditoria::NO_VERIFICABLE, "La carga {$carga->id} no tiene archivo guardado.");
        }

        if (! Storage::disk('local')->exists($carga->archivo)) {
            return self::control(VerificarAuditoria::NO_VERIFICABLE, "No está el archivo de la carga {$carga->id} ({$carga->archivo}).");
        }

        if ($carga->sha256 === null) {
            return self::control(VerificarAuditoria::NO_VERIFICABLE, "La carga {$carga->id} no registra el SHA-256 de su archivo.");
        }

        try {
            $calculado = self::sha256DelArchivo($carga->archivo);
        } catch (RuntimeException) {
            return self::control(VerificarAuditoria::NO_VERIFICABLE, "No se pudo leer el archivo de la carga {$carga->id} ({$carga->archivo}).");
        }

        if (! hash_equals($carga->sha256, $calculado)) {
            return self::control(VerificarAuditoria::DIFERENTE, "El archivo de la carga {$carga->id} no coincide con su SHA-256: registrado {$carga->sha256}, calculado {$calculado}.");
        }

        return self::control(VerificarAuditoria::OK, "Carga {$carga->id}: el archivo está y su SHA-256 coincide.");
    }

    private static function sha256DelArchivo(string $ruta): string
    {
        $stream = self::abrir($ruta);

        try {
            $contexto = hash_init('sha256');
            hash_update_stream($contexto, $stream);

            return hash_final($contexto);
        } finally {
            fclose($stream);
        }
    }

    /**
     * Los tickets que la carga incorporó, por fecha de venta, sin los de las fechas descartadas al confirmarla.
     * Los suma a los presentes en el sorteo.
     *
     * @param  array<int, int>  $presentes  Ticket => id de la carga que lo incorporó
     * @return array<string, list<int>>
     */
    private static function leerTickets(ImportLog $carga, array &$presentes): array
    {
        $stream = self::abrir((string) $carga->archivo);
        $tickets = [];

        try {
            while (($linea = ImportarArchivoPoceada::leerLinea($stream)) !== null) {
                $leida = LeerLineaPoceada::execute($linea[0]);

                if ($leida['tipo'] !== 'ticket') {
                    continue;
                }

                $ticket = (int) $leida['ticket']['id_ticket'];

                if (isset($presentes[$ticket])) {
                    continue;
                }

                $presentes[$ticket] = $carga->id;
                $tickets[$leida['ticket']['fecha_venta']][] = $ticket;
            }
        } finally {
            fclose($stream);
        }

        foreach ($carga->fechas_descartadas ?? [] as $fecha) {
            self::quitar($presentes, [$fecha => $tickets[$fecha] ?? []], $carga->id);
            unset($tickets[$fecha]);
        }

        return $tickets;
    }

    /**
     * Saca de los presentes los tickets que había incorporado una carga descartada.
     *
     * @param  array<int, int>  $presentes
     * @param  array<string, list<int>>|null  $tickets
     */
    private static function quitar(array &$presentes, ?array $tickets, int $cargaId): void
    {
        foreach ($tickets ?? [] as $porFecha) {
            foreach ($porFecha as $ticket) {
                if (($presentes[$ticket] ?? null) === $cargaId) {
                    unset($presentes[$ticket]);
                }
            }
        }
    }

    /**
     * @return resource
     */
    private static function abrir(string $ruta)
    {
        $stream = Storage::disk('local')->readStream($ruta);

        if (! is_resource($stream)) {
            throw new RuntimeException("No se pudo abrir el archivo {$ruta}.");
        }

        return $stream;
    }

    /**
     * @return array{resultado: string, detalle: string}
     */
    private static function control(string $resultado, string $detalle): array
    {
        return ['resultado' => $resultado, 'detalle' => $detalle];
    }
}
