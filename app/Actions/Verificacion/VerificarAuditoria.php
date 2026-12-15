<?php

namespace App\Actions\Verificacion;

use App\Actions\Action;
use App\Actions\Poceada\ConfirmarImportacionPoceada;
use App\Enums\ImportStatus;
use App\Enums\ModalidadSorteo;
use App\Enums\TipoInstancia;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\SorteoAudit;
use App\Models\TicketPoceada;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ColeccionDeModelos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * VerificarAuditoria
 *
 * Comprueba un sorteo realizado a partir de su registro en sorteo_audits, sin modificar nada (sección 9 de las
 * especificaciones). Vuelve a armar la lista que se sorteó y compara con la auditoría la cantidad de
 * participantes (N), el SHA-256 de la lista y el participante que ocupa el índice sorteado. También compara
 * con la auditoría los ganadores registrados.
 *
 * En Poceada la lista se arma dos veces, de la misma forma que ArmarListaPoceada: desde los archivos .txt
 * guardados (TicketsDeLosArchivosPoceada) y desde tickets_poceada. Se toman los tickets de las cargas que
 * registra la auditoría, de su fecha de venta (diaria) o de sus fechas de venta (final), ordenados por número,
 * y se quitan los ganadores de los sorteos anteriores de la instancia con la misma lista.
 *
 * En padrón el CSV no se guarda: la lista se reconstruye desde participantes_sorteo volviendo a poner a cada
 * ganador en el índice sorteado, del último sorteo de la instancia al primero (procedimiento 9.2).
 *
 * Cada comprobación da OK, DIFERENTE o NO VERIFICABLE, con el motivo. La auditoría da DIFERENTE si alguna
 * comprobación lo es; si no, NO VERIFICABLE si alguna lo es; si no, OK.
 *
 * @phpstan-type Comprobacion array{comprobacion: string, resultado: string, detalle: string}
 * @phpstan-type Verificacion array{auditoria_id: int, instancia_id: int, instancia: string, sorteo_id: int, sorteo: string, modalidad: string, realizada_en: string|null, anulada_en: string|null, ganador: string, indice: int|null, participantes: int, resultado: string, motivo: string, comprobaciones: list<Comprobacion>, avisos: list<string>}
 */
abstract class VerificarAuditoria extends Action
{
    public const OK = 'OK';

    public const DIFERENTE = 'DIFERENTE';

    public const NO_VERIFICABLE = 'NO VERIFICABLE';

    private const LISTA_DE_LOS_ARCHIVOS = 'Lista desde los archivos';

    private const LISTA_DE_LA_BASE = 'Lista desde tickets_poceada';

    private const LISTA_RECONSTRUIDA = 'Lista reconstruida (9.2)';

    /**
     * @return Verificacion
     */
    public static function execute(SorteoAudit $auditoria): array
    {
        return self::varias(collect([$auditoria]))[0];
    }

    /**
     * Verifica varias auditorías. Los archivos de cada sorteo Poceada se leen una sola vez y la lista de cada
     * instancia de padrón se reconstruye una sola vez.
     *
     * @param  Collection<int, SorteoAudit>  $auditorias
     * @return list<Verificacion>
     */
    public static function varias(Collection $auditorias): array
    {
        $auditorias = (new ColeccionDeModelos($auditorias->all()))->loadMissing('instanciaSorteo.sorteo');

        $archivosPorSorteo = [];
        $padronPorInstancia = [];
        $resultados = [];

        foreach ($auditorias as $auditoria) {
            $resultados[] = self::verificar($auditoria, $auditorias, $archivosPorSorteo, $padronPorInstancia);
        }

        return $resultados;
    }

    /**
     * @param  Collection<int, SorteoAudit>  $todas
     * @param  array<int, array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>>  $archivosPorSorteo
     * @param  array<int, array<int, Comprobacion>>  $padronPorInstancia
     * @return Verificacion
     */
    private static function verificar(SorteoAudit $auditoria, Collection $todas, array &$archivosPorSorteo, array &$padronPorInstancia): array
    {
        $snapshot = $auditoria->snapshot_data ?? [];
        $instancia = $auditoria->instanciaSorteo;
        $sorteo = $instancia->sorteo;
        $modalidad = $snapshot['modalidad'] ?? $sorteo->modalidad->value;
        $anuladaEn = self::anuladaEn($auditoria);

        if ($modalidad === ModalidadSorteo::Poceada->value) {
            $archivosPorSorteo[$sorteo->id] ??= self::leerArchivos($sorteo->id, $todas);
            [$comprobaciones, $avisos] = self::verificarPoceada($auditoria, $snapshot, $archivosPorSorteo[$sorteo->id]);
        } else {
            $padronPorInstancia[$instancia->id] ??= self::reconstruirPadron($instancia);
            [$comprobaciones, $avisos] = self::verificarPadron($auditoria, $snapshot, $padronPorInstancia[$instancia->id]);
        }

        if ($anuladaEn !== null) {
            array_unshift($avisos, 'Anulada por un reseteo el '.$anuladaEn->format('d/m/Y H:i:s').'.');
        }

        $resultado = self::resultadoGeneral($comprobaciones);

        $motivo = $resultado === self::OK
            ? 'Coinciden todas las comprobaciones.'
            : implode(' ', array_column(array_filter($comprobaciones, fn (array $comprobacion): bool => $comprobacion['resultado'] === $resultado), 'detalle'));

        return [
            'auditoria_id' => $auditoria->id,
            'instancia_id' => $instancia->id,
            'instancia' => $instancia->nombre,
            'sorteo_id' => $sorteo->id,
            'sorteo' => $sorteo->nombre,
            'modalidad' => $modalidad,
            'realizada_en' => $auditoria->created_at?->toIso8601String(),
            'anulada_en' => $anuladaEn?->toIso8601String(),
            'ganador' => $auditoria->winning_carton_number,
            'indice' => isset($snapshot['random_index_selected']) ? (int) $snapshot['random_index_selected'] : null,
            'participantes' => (int) $auditoria->participants_pool_size,
            'resultado' => $resultado,
            'motivo' => $motivo,
            'comprobaciones' => $comprobaciones,
            'avisos' => $avisos,
        ];
    }

    /**
     * @param  list<Comprobacion>  $comprobaciones
     */
    private static function resultadoGeneral(array $comprobaciones): string
    {
        $resultados = array_column($comprobaciones, 'resultado');

        return match (true) {
            in_array(self::DIFERENTE, $resultados, true) => self::DIFERENTE,
            in_array(self::NO_VERIFICABLE, $resultados, true) => self::NO_VERIFICABLE,
            default => self::OK,
        };
    }

    /**
     * Lee los archivos de las cargas que citan las auditorías Poceada del sorteo, y los de las cargas anteriores.
     *
     * @param  Collection<int, SorteoAudit>  $auditorias
     * @return array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>
     */
    private static function leerArchivos(int $sorteoId, Collection $auditorias): array
    {
        $cargaIds = $auditorias
            ->filter(fn (SorteoAudit $auditoria): bool => $auditoria->instanciaSorteo->sorteo_id === $sorteoId)
            ->flatMap(fn (SorteoAudit $auditoria): array => self::idsDeCargas($auditoria->snapshot_data ?? []))
            ->unique()
            ->values()
            ->all();

        return $cargaIds === [] ? [] : TicketsDeLosArchivosPoceada::execute($sorteoId, max($cargaIds), $cargaIds);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<int>
     */
    private static function idsDeCargas(array $snapshot): array
    {
        return collect($snapshot['importaciones'] ?? [])
            ->pluck('id')
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>  $archivos
     * @return array{0: list<Comprobacion>, 1: list<string>}
     */
    private static function verificarPoceada(SorteoAudit $auditoria, array $snapshot, array $archivos): array
    {
        $importaciones = $snapshot['importaciones'] ?? null;

        if (! is_array($importaciones) || $importaciones === []) {
            return [[self::comprobacion('Cargas de la lista', self::NO_VERIFICABLE, 'La auditoría no registra las cargas con que se armó la lista.')], []];
        }

        $cargaIds = self::idsDeCargas($snapshot);
        $fechas = self::fechasDeVenta($auditoria, $snapshot);
        $comprobaciones = [self::comprobarCargas($importaciones, $archivos)];

        if (is_string($fechas)) {
            $comprobaciones[] = self::comprobacion('Lista recalculada', self::NO_VERIFICABLE, $fechas);
        } else {
            $excluidos = self::ganadoresAnteriores($auditoria, $snapshot);
            $comprobaciones[] = self::listaDesdeLosArchivos($auditoria, $snapshot, $cargaIds, $fechas, $excluidos, $archivos);
            $comprobaciones[] = self::listaDesdeLaBase($auditoria, $snapshot, $cargaIds, $fechas, $excluidos);
        }

        [$ganador, $avisos] = self::ganadorRegistrado($auditoria, $snapshot, $cargaIds);

        if ($ganador !== null) {
            $comprobaciones[] = $ganador;
        }

        return [$comprobaciones, $avisos];
    }

    /**
     * Cada carga de la auditoría sigue en import_logs con el mismo SHA-256 y las mismas fechas descartadas al
     * confirmarla, y su archivo está y coincide.
     *
     * @param  array<int, mixed>  $importaciones
     * @param  array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>  $archivos
     * @return Comprobacion
     */
    private static function comprobarCargas(array $importaciones, array $archivos): array
    {
        $nombre = 'Archivos de las cargas';
        $registradas = ImportLog::query()
            ->whereKey(collect($importaciones)->pluck('id')->filter(fn (mixed $id): bool => is_numeric($id))->all())
            ->get(['id', 'sha256', 'fechas_descartadas'])
            ->keyBy('id');
        $problemas = [];

        foreach ($importaciones as $importacion) {
            $id = (int) ($importacion['id'] ?? 0);
            $carga = $registradas->get($id);

            if ($carga === null) {
                $problemas[] = self::comprobacion($nombre, self::NO_VERIFICABLE, "La carga {$id} ya no está en import_logs.");

                continue;
            }

            if (! hash_equals((string) $carga->sha256, (string) ($importacion['sha256'] ?? ''))) {
                $problemas[] = self::comprobacion($nombre, self::DIFERENTE, "El SHA-256 de la carga {$id} en import_logs no es el que registra la auditoría.");
            }

            if (($carga->fechas_descartadas ?? []) !== ($importacion['fechas_descartadas'] ?? [])) {
                $problemas[] = self::comprobacion($nombre, self::DIFERENTE, "Las fechas descartadas al confirmar la carga {$id} en import_logs no son las que registra la auditoría.");
            }

            $archivo = $archivos[$id]['archivo'] ?? self::comprobacion($nombre, self::NO_VERIFICABLE, "No se controló el archivo de la carga {$id}.");

            if ($archivo['resultado'] !== self::OK) {
                $problemas[] = self::comprobacion($nombre, $archivo['resultado'], $archivo['detalle']);
            }
        }

        if ($problemas === []) {
            $cantidad = count($importaciones);

            return self::comprobacion($nombre, self::OK, $cantidad === 1
                ? 'El archivo de la carga está y su SHA-256 coincide con import_logs y con la auditoría.'
                : "Los archivos de las {$cantidad} cargas están y su SHA-256 coincide con import_logs y con la auditoría.");
        }

        return self::comprobacion($nombre, self::resultadoGeneral($problemas), implode(' ', array_column($problemas, 'detalle')));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<int>  $cargaIds
     * @param  list<string>  $fechas
     * @param  array<string, true>  $excluidos
     * @param  array<int, array{archivo: array{resultado: string, detalle: string}|null, tickets: array<string, list<int>>|null, motivo: string|null}>  $archivos
     * @return Comprobacion
     */
    private static function listaDesdeLosArchivos(SorteoAudit $auditoria, array $snapshot, array $cargaIds, array $fechas, array $excluidos, array $archivos): array
    {
        $tickets = [];

        foreach ($cargaIds as $cargaId) {
            $carga = $archivos[$cargaId] ?? null;

            if ($carga === null || $carga['tickets'] === null) {
                return self::comprobacion(self::LISTA_DE_LOS_ARCHIVOS, self::NO_VERIFICABLE, $carga['motivo'] ?? "No se leyó el archivo de la carga {$cargaId}.");
            }

            foreach ($fechas as $fecha) {
                foreach ($carga['tickets'][$fecha] ?? [] as $ticket) {
                    $tickets[] = $ticket;
                }
            }
        }

        sort($tickets, SORT_NUMERIC);

        return self::compararLista(self::LISTA_DE_LOS_ARCHIVOS, self::comoNumerosDeTicket($tickets), $excluidos, $auditoria, $snapshot);
    }

    /**
     * @param  list<int>  $tickets  Ordenados
     * @return Generator<int, string>
     */
    private static function comoNumerosDeTicket(array $tickets): Generator
    {
        $anterior = null;

        foreach ($tickets as $ticket) {
            if ($ticket !== $anterior) {
                yield str_pad((string) $ticket, 18, '0', STR_PAD_LEFT);
            }

            $anterior = $ticket;
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<int>  $cargaIds
     * @param  list<string>  $fechas
     * @param  array<string, true>  $excluidos
     * @return Comprobacion
     */
    private static function listaDesdeLaBase(SorteoAudit $auditoria, array $snapshot, array $cargaIds, array $fechas, array $excluidos): array
    {
        $cargas = ImportLog::query()->whereKey($cargaIds)->get(['id', 'status'])->keyBy('id');

        foreach ($cargaIds as $cargaId) {
            $carga = $cargas->get($cargaId);

            if ($carga === null) {
                return self::comprobacion(self::LISTA_DE_LA_BASE, self::NO_VERIFICABLE, "La carga {$cargaId} ya no está en import_logs.");
            }

            if ($carga->status !== ImportStatus::Completada) {
                return self::comprobacion(self::LISTA_DE_LA_BASE, self::NO_VERIFICABLE, "La carga {$cargaId} está {$carga->status->value}: sus tickets ya no están en tickets_poceada.");
            }
        }

        $cartones = TicketPoceada::query()
            ->toBase()
            ->where('sorteo_id', $auditoria->instanciaSorteo->sorteo_id)
            ->whereIn('import_log_id', $cargaIds)
            ->where(fn ($query) => ConfirmarImportacionPoceada::conFechaDeVentaEn($query, $fechas))
            ->select('id_ticket')
            ->lazyById(10000, 'id_ticket')
            ->map(fn (object $ticket): string => $ticket->id_ticket);

        return self::compararLista(self::LISTA_DE_LA_BASE, $cartones, $excluidos, $auditoria, $snapshot);
    }

    /**
     * Fechas de venta (Y-m-d) de los tickets de la lista, o por qué la auditoría no permite saberlas.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>|string
     */
    private static function fechasDeVenta(SorteoAudit $auditoria, array $snapshot): array|string
    {
        $tipo = $snapshot['tipo_instancia'] ?? $auditoria->instanciaSorteo->tipo?->value;

        if ($tipo === TipoInstancia::Final->value) {
            $fechas = $snapshot['fechas_de_venta'] ?? null;

            return is_array($fechas)
                ? array_values(array_map('strval', $fechas))
                : 'La auditoría no registra las fechas de venta con que se armó la lista de la final.';
        }

        $fecha = $snapshot['fecha_venta'] ?? null;

        return is_string($fecha) ? [$fecha] : 'La auditoría no registra la fecha de venta de la diaria.';
    }

    /**
     * Ganadores de los sorteos anteriores de la instancia con la misma lista (misma fecha de armado): cuando se
     * realizó este sorteo ya no estaban en ella.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, true>
     */
    private static function ganadoresAnteriores(SorteoAudit $auditoria, array $snapshot): array
    {
        $armadaEn = $snapshot['lista_armada_en'] ?? null;

        return SorteoAudit::query()
            ->where('instancia_sorteo_id', $auditoria->instancia_sorteo_id)
            ->where('id', '<', $auditoria->id)
            ->get(['id', 'winning_carton_number', 'snapshot_data'])
            ->filter(fn (SorteoAudit $anterior): bool => $armadaEn === null || ($anterior->snapshot_data['lista_armada_en'] ?? null) === $armadaEn)
            ->mapWithKeys(fn (SorteoAudit $anterior): array => [$anterior->winning_carton_number => true])
            ->all();
    }

    /**
     * @param  iterable<string>  $cartones  La lista armada, en el orden en que se sortea
     * @param  array<string, true>  $excluidos  Los que ya no estaban en la lista cuando se sorteó
     * @param  array<string, mixed>  $snapshot
     * @return Comprobacion
     */
    private static function compararLista(string $nombre, iterable $cartones, array $excluidos, SorteoAudit $auditoria, array $snapshot): array
    {
        $indice = $snapshot['random_index_selected'] ?? null;

        if (! is_numeric($indice)) {
            return self::comprobacion($nombre, self::NO_VERIFICABLE, 'La auditoría no registra el índice sorteado.');
        }

        return self::compararConAuditoria($nombre, self::recorrer($cartones, $excluidos, (int) $indice), (int) $indice, $auditoria, $snapshot);
    }

    /**
     * Cuenta la lista, calcula su SHA-256 (un participante por línea, cada uno seguido de un salto de línea) y
     * toma el participante del índice, contando desde cero.
     *
     * @param  iterable<string>  $cartones
     * @param  array<string, true>  $excluidos
     * @return array{n: int, sha256: string, en_indice: string|null}
     */
    private static function recorrer(iterable $cartones, array $excluidos, int $indice): array
    {
        $contexto = hash_init('sha256');
        $cantidad = 0;
        $enIndice = null;

        foreach ($cartones as $carton) {
            if (isset($excluidos[$carton])) {
                continue;
            }

            if ($cantidad === $indice) {
                $enIndice = $carton;
            }

            hash_update($contexto, $carton."\n");
            $cantidad++;
        }

        return ['n' => $cantidad, 'sha256' => hash_final($contexto), 'en_indice' => $enIndice];
    }

    /**
     * @param  array{n: int, sha256: string, en_indice: string|null}  $lista
     * @param  array<string, mixed>  $snapshot
     * @return Comprobacion
     */
    private static function compararConAuditoria(string $nombre, array $lista, int $indice, SorteoAudit $auditoria, array $snapshot): array
    {
        $participantes = (int) $auditoria->participants_pool_size;
        $ganador = $auditoria->winning_carton_number;
        $sha256 = $snapshot['pool_sha256'] ?? null;
        $diferencias = [];

        if ($lista['n'] !== $participantes) {
            $diferencias[] = "N es {$participantes} en la auditoría y {$lista['n']} en la lista recalculada";
        }

        if (is_string($sha256) && ! hash_equals($sha256, $lista['sha256'])) {
            $diferencias[] = "el SHA-256 de la lista recalculada ({$lista['sha256']}) no es el de la auditoría ({$sha256})";
        }

        if ($lista['en_indice'] !== $ganador) {
            $diferencias[] = $lista['en_indice'] === null
                ? "el índice {$indice} queda fuera de la lista recalculada"
                : "en el índice {$indice} está {$lista['en_indice']}, no el ganador {$ganador}";
        }

        if ($diferencias !== []) {
            return self::comprobacion($nombre, self::DIFERENTE, ucfirst(implode('; ', $diferencias)).'.');
        }

        return self::comprobacion($nombre, self::OK, is_string($sha256)
            ? "N = {$participantes}, el SHA-256 coincide y en el índice {$indice} está el ganador."
            : "N = {$participantes} y en el índice {$indice} está el ganador. La auditoría no registra el SHA-256 de la lista.");
    }

    /**
     * Los registros de ganadores que cita la auditoría son de la instancia y del participante sorteado. En
     * Poceada, además, su ticket es de una de las cargas de la auditoría.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  list<int>|null  $cargaIds  En Poceada, las cargas de la auditoría; null en padrón
     * @return array{0: Comprobacion|null, 1: list<string>} La comprobación (null si no corresponde) y los avisos
     */
    private static function ganadorRegistrado(SorteoAudit $auditoria, array $snapshot, ?array $cargaIds): array
    {
        $nombre = 'Ganador registrado';
        $ids = self::idsDeGanadores($snapshot);
        $ganadorSorteado = $auditoria->winning_carton_number;

        if ($ids === []) {
            return [self::comprobacion($nombre, self::NO_VERIFICABLE, 'La auditoría no registra los ganadores.'), []];
        }

        $ganadores = Ganador::query()->with(['ticketPoceada', 'inscripto'])->whereKey($ids)->get();
        $faltan = count($ids) - $ganadores->count();

        if ($faltan > 0) {
            if (self::anuladaEn($auditoria) !== null) {
                return [null, ['Los ganadores de este sorteo se borraron con el reseteo que lo anuló: no se comparan.']];
            }

            return [self::comprobacion($nombre, self::NO_VERIFICABLE, "Faltan {$faltan} de los ".count($ids).' registros de ganadores que cita la auditoría.'), []];
        }

        $diferencias = [];

        foreach ($ganadores as $ganador) {
            if ((int) $ganador->instancia_sorteo_id !== (int) $auditoria->instancia_sorteo_id) {
                $diferencias[] = "el ganador {$ganador->id} es de otra instancia";
            }

            if ($ganador->carton_number !== $ganadorSorteado) {
                $diferencias[] = "el ganador {$ganador->id} tiene el número {$ganador->carton_number}, no {$ganadorSorteado}";
            }

            $diferencia = $cargaIds === null
                ? self::diferenciaDelTitular($ganador, $ganadorSorteado)
                : self::diferenciaDelTicket($ganador, $ganadorSorteado, $cargaIds);

            if ($diferencia !== null) {
                $diferencias[] = $diferencia;
            }
        }

        if ($diferencias !== []) {
            return [self::comprobacion($nombre, self::DIFERENTE, ucfirst(implode('; ', $diferencias)).'.'), []];
        }

        $detalle = $ganadores->count() === 1
            ? "El ganador {$ganadores->first()->id} tiene el número {$ganadorSorteado}."
            : "Los {$ganadores->count()} ganadores registrados tienen el número {$ganadorSorteado}.";

        return [self::comprobacion($nombre, self::OK, $detalle), []];
    }

    /**
     * @param  list<int>  $cargaIds
     */
    private static function diferenciaDelTicket(Ganador $ganador, string $ganadorSorteado, array $cargaIds): ?string
    {
        $ticket = $ganador->ticketPoceada;

        return match (true) {
            $ticket === null => "el ganador {$ganador->id} no tiene ticket",
            $ticket->id_ticket !== $ganadorSorteado => "el ticket del ganador {$ganador->id} es {$ticket->id_ticket}",
            ! in_array((int) $ticket->import_log_id, $cargaIds, true) => "el ticket del ganador {$ganador->id} es de la carga {$ticket->import_log_id}, que la auditoría no cita",
            default => null,
        };
    }

    private static function diferenciaDelTitular(Ganador $ganador, string $ganadorSorteado): ?string
    {
        $inscripto = $ganador->inscripto;

        return $inscripto !== null && $inscripto->carton_number !== $ganadorSorteado
            ? "el titular del ganador {$ganador->id} tiene el cartón {$inscripto->carton_number}"
            : null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<int>
     */
    private static function idsDeGanadores(array $snapshot): array
    {
        return array_values(array_map('intval', array_filter((array) ($snapshot['ganadores_ids'] ?? []), 'is_numeric')));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<int, Comprobacion>  $reconstruccion  La de la instancia, por id de auditoría
     * @return array{0: list<Comprobacion>, 1: list<string>}
     */
    private static function verificarPadron(SorteoAudit $auditoria, array $snapshot, array $reconstruccion): array
    {
        $avisos = ['El CSV del padrón no se guarda: la lista no se puede recalcular desde el archivo original. Se reconstruye desde participantes_sorteo (procedimiento 9.2).'];
        $importacionId = $snapshot['import_log_id'] ?? null;
        $sha256 = is_numeric($importacionId) ? ImportLog::query()->whereKey((int) $importacionId)->value('sha256') : null;

        if ($sha256 !== null) {
            $avisos[] = "La importación {$importacionId} registra el SHA-256 del CSV ({$sha256}): quien conserve el archivo puede compararlo.";
        }

        $comprobaciones = [$reconstruccion[$auditoria->id] ?? self::comprobacion(self::LISTA_RECONSTRUIDA, self::NO_VERIFICABLE, 'No se pudo reconstruir la lista.')];
        [$ganador, $avisosDelGanador] = self::ganadorRegistrado($auditoria, $snapshot, null);

        if ($ganador !== null) {
            $comprobaciones[] = $ganador;
        }

        return [$comprobaciones, [...$avisos, ...$avisosDelGanador]];
    }

    /**
     * Reconstruye la lista de cada sorteo de la instancia desde la que quedó en participantes_sorteo: del último
     * sorteo al primero, vuelve a poner al ganador en el índice sorteado y compara con la auditoría. Solo se
     * puede mientras la lista no se haya vuelto a armar ni vaciado después del sorteo. Si entre un sorteo y otro
     * posterior de la instancia ganaron cartones en otras instancias, pudieron descartarse de la lista y la
     * reconstrucción no es posible.
     *
     * @return array<int, Comprobacion> Por id de auditoría
     */
    private static function reconstruirPadron(InstanciaSorteo $instancia): array
    {
        $lista = ParticipanteSorteo::query()->where('instancia_sorteo_id', $instancia->id)->orderBy('id')->pluck('carton_number')->all();
        $armadaEn = ParticipanteSorteo::query()->where('instancia_sorteo_id', $instancia->id)->max('procesado_en');
        $armadaEn = $armadaEn === null ? null : Carbon::parse($armadaEn);
        $auditorias = SorteoAudit::query()->where('instancia_sorteo_id', $instancia->id)->orderByDesc('id')->get();

        $resultados = [];
        $cortada = null;
        $comprometida = null;
        $masReciente = null;

        foreach ($auditorias as $auditoria) {
            $snapshot = $auditoria->snapshot_data ?? [];
            $motivo = self::motivoParaNoReconstruir($auditoria, $snapshot, $instancia, $armadaEn) ?? $cortada;

            if ($motivo !== null) {
                $resultados[$auditoria->id] = self::comprobacion(self::LISTA_RECONSTRUIDA, self::NO_VERIFICABLE, $motivo);
                $cortada ??= "No se reconstruye: tampoco se pudo con la auditoría {$auditoria->id}, posterior.";

                continue;
            }

            $ganador = $auditoria->winning_carton_number;
            $indice = (int) $snapshot['random_index_selected'];

            if (in_array($ganador, $lista, true) || $indice > count($lista)) {
                $resultados[$auditoria->id] = self::comprobacion(self::LISTA_RECONSTRUIDA, self::DIFERENTE, in_array($ganador, $lista, true)
                    ? "El cartón ganador {$ganador} sigue en la lista de la instancia."
                    : "El índice {$indice} queda fuera de la lista, que tiene ".count($lista).' cartones sin el ganador.');
                $cortada = "No se reconstruye: falló la reconstrucción de la auditoría {$auditoria->id}, posterior.";

                continue;
            }

            array_splice($lista, $indice, 0, [$ganador]);
            $masReciente ??= $auditoria;
            $comprobacion = self::compararConAuditoria(self::LISTA_RECONSTRUIDA, self::recorrer($lista, [], $indice), $indice, $auditoria, $snapshot);

            if ($comprobacion['resultado'] === self::DIFERENTE) {
                $causa = $comprometida ?? self::posiblesDescartes($auditoria, $masReciente, $instancia);

                if ($causa !== null) {
                    $comprobacion = self::comprobacion(self::LISTA_RECONSTRUIDA, self::NO_VERIFICABLE, $comprobacion['detalle'].' '.$causa);
                }

                $comprometida ??= "La reconstrucción de la auditoría {$auditoria->id}, posterior, tampoco coincidió.";
            }

            $resultados[$auditoria->id] = $comprobacion;
        }

        return $resultados;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private static function motivoParaNoReconstruir(SorteoAudit $auditoria, array $snapshot, InstanciaSorteo $instancia, ?Carbon $armadaEn): ?string
    {
        $anuladaEn = self::anuladaEn($auditoria);

        if ($anuladaEn !== null) {
            return 'Anulada por un reseteo el '.$anuladaEn->format('d/m/Y H:i:s').': la lista de la instancia se vació.';
        }

        $ganadores = self::idsDeGanadores($snapshot);

        if ($ganadores !== [] && Ganador::query()->whereKey($ganadores)->count() < count($ganadores)) {
            return 'Los ganadores de este sorteo ya no están registrados: la lista de la instancia se vació con un reseteo.';
        }

        if ($armadaEn !== null && $auditoria->created_at !== null && $auditoria->created_at->lt($armadaEn)) {
            return 'La lista de la instancia se volvió a armar el '.$armadaEn->format('d/m/Y H:i:s').', después de este sorteo.';
        }

        $importacionId = $snapshot['import_log_id'] ?? null;

        if ((int) $importacionId !== (int) $instancia->import_log_id) {
            return "La lista de la instancia es de la importación {$instancia->import_log_id}, no de la de este sorteo ({$importacionId}).";
        }

        if (! is_numeric($snapshot['random_index_selected'] ?? null)) {
            return 'La auditoría no registra el índice sorteado.';
        }

        return null;
    }

    /**
     * Si entre este sorteo y el más reciente de la instancia ganaron cartones en otras instancias del sorteo:
     * los sorteos posteriores de la instancia pudieron sacarlos de la lista.
     */
    private static function posiblesDescartes(SorteoAudit $auditoria, SorteoAudit $masReciente, InstanciaSorteo $instancia): ?string
    {
        if ($masReciente->is($auditoria)) {
            return null;
        }

        $hubo = Ganador::query()
            ->where('instancia_sorteo_id', '!=', $instancia->id)
            ->whereHas('instanciaSorteo', fn (Builder $otra) => $otra->where('sorteo_id', $instancia->sorteo_id))
            ->where('created_at', '>=', $auditoria->created_at)
            ->where('created_at', '<=', $masReciente->created_at)
            ->exists();

        return $hubo
            ? "Entre este sorteo y el de la auditoría {$masReciente->id} ganaron cartones en otras instancias del sorteo, que pudieron descartarse de la lista: la reconstrucción no es posible (ver 9.2)."
            : null;
    }

    /**
     * Cuándo anuló la auditoría un reseteo de ganadores, o null. Funciona aunque la columna todavía no exista.
     */
    private static function anuladaEn(SorteoAudit $auditoria): ?Carbon
    {
        $anuladaEn = $auditoria->getAttribute('anulada_en');

        return $anuladaEn === null ? null : Carbon::parse($anuladaEn);
    }

    /**
     * @return Comprobacion
     */
    private static function comprobacion(string $comprobacion, string $resultado, string $detalle): array
    {
        return ['comprobacion' => $comprobacion, 'resultado' => $resultado, 'detalle' => $detalle];
    }
}
