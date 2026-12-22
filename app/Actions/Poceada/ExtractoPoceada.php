<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\DisenoExtracto;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Models\Ganador;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * ExtractoPoceada
 *
 * Datos del extracto de ganadores de Estímulo Poceada. El título es el nombre del sorteo; arriba va el día del
 * sorteo. El de una diaria lista sus ganadores. El final lista los de todas las instancias del sorteo: cada
 * diaria por fecha de venta y la final al cierre. Se descarga desde la final o, con todas las instancias
 * finalizadas, desde el sorteo, aunque no tenga final. En cada parte los ganadores se agrupan por zona de venta
 * y, dentro de la zona, siguen el orden de los premios y del sorteo. El diseño es el elegido en el sorteo.
 * Solo lee: no cambia nada.
 */
abstract class ExtractoPoceada extends Action
{
    /**
     * Cargo de cada espacio de firma, de izquierda a derecha, cuando el sorteo no tiene uno cargado.
     */
    public const CARGOS_POR_DEFECTO = ['ESCRIBANO/A', 'DIRECCIÓN DE QUINIELA'];

    /**
     * Si la instancia tiene extracto: es de Estímulo Poceada, finalizó y tiene ganadores.
     */
    public static function disponible(InstanciaSorteo $instancia): bool
    {
        return $instancia->estado === InstanciaStatus::Finalizada
            && $instancia->sorteo->esPoceada()
            && $instancia->ganadores()->exists();
    }

    /**
     * Si el sorteo tiene extracto final: es de Estímulo Poceada, todas sus instancias finalizaron y alguna tiene
     * ganadores.
     */
    public static function finalDisponible(Sorteo $sorteo): bool
    {
        return $sorteo->esPoceada()
            && $sorteo->instancias()->exists()
            && ! $sorteo->instancias()->whereNot('estado', InstanciaStatus::Finalizada)->exists()
            && $sorteo->instancias()->whereHas('ganadores')->exists();
    }

    /**
     * Extracto de la instancia: el de su diaria o, si es la final, el final del sorteo.
     *
     * @return array{diseno: DisenoExtracto, dia: string|null, fecha: string|null, hora: string|null, numero: int|null, titulo: string, secciones: list<array{titulo: string|null, numero: int|null, zonas: list<array{zona: int, ganadores: list<array{ticket: string, agencia: int, subagencia: int, localidad: string, venta: string, premio: string}>}>}>, firmantes: list<array{nombre: string, cargo: string}>, archivo: string}
     */
    public static function execute(InstanciaSorteo $instancia): array
    {
        return self::armar($instancia, $instancia->esFinal());
    }

    /**
     * Extracto final de un sorteo con extracto final disponible, tenga final o no. Arriba lleva el día de la
     * última parte: la final o, si no hay, la diaria de la última fecha de venta.
     *
     * @return array{diseno: DisenoExtracto, dia: string|null, fecha: string|null, hora: string|null, numero: int|null, titulo: string, secciones: list<array{titulo: string|null, numero: int|null, zonas: list<array{zona: int, ganadores: list<array{ticket: string, agencia: int, subagencia: int, localidad: string, venta: string, premio: string}>}>}>, firmantes: list<array{nombre: string, cargo: string}>, archivo: string}
     */
    public static function final(Sorteo $sorteo): array
    {
        return self::armar(self::instanciasConGanadores($sorteo->id)->last(), true);
    }

    /**
     * Arma el extracto de la instancia sola o, si es final, el de todo su sorteo con el día de la instancia.
     *
     * @return array{diseno: DisenoExtracto, dia: string|null, fecha: string|null, hora: string|null, numero: int|null, titulo: string, secciones: list<array{titulo: string|null, numero: int|null, zonas: list<array{zona: int, ganadores: list<array{ticket: string, agencia: int, subagencia: int, localidad: string, venta: string, premio: string}>}>}>, firmantes: list<array{nombre: string, cargo: string}>, archivo: string}
     */
    private static function armar(InstanciaSorteo $instancia, bool $esFinal): array
    {
        $fecha = self::fechaDelSorteo($instancia);
        $fechaDelArchivo = $esFinal ? $fecha : self::fechaDeLaParte($instancia);
        $nombreDelSorteo = mb_strtoupper(trim($instancia->sorteo->nombre));

        $instancias = $esFinal
            ? self::instanciasConGanadores($instancia->sorteo_id)
            : new Collection([$instancia]);

        $secciones = $instancias->map(fn (InstanciaSorteo $parte): array => [
            'titulo' => $esFinal ? self::tituloDeLaParte($parte) : null,
            'numero' => self::numeroDePoceada($parte),
            'zonas' => self::zonas($parte),
        ])->values()->all();

        return [
            'diseno' => $instancia->sorteo->diseno_extracto,
            'dia' => $fecha ? self::dia($fecha) : null,
            'fecha' => $fecha?->format('d/m/y'),
            'hora' => $instancia->fecha_ejecucion?->format('H:i'),
            'numero' => $esFinal ? null : $secciones[0]['numero'],
            'titulo' => $esFinal ? "EXTRACTO FINAL: {$nombreDelSorteo}" : $nombreDelSorteo,
            'secciones' => $secciones,
            'firmantes' => self::firmantes($instancia->sorteo),
            'archivo' => ($esFinal ? 'extracto-final-poceada-' : 'extracto-poceada-')
                .($fechaDelArchivo ? $fechaDelArchivo->format('Y-m-d') : 'instancia-'.$instancia->id).'.pdf',
        ];
    }

    /**
     * Instancias del sorteo con ganadores: las diarias por fecha de venta y la final al cierre.
     *
     * @return Collection<int, InstanciaSorteo>
     */
    private static function instanciasConGanadores(int $sorteoId): Collection
    {
        return InstanciaSorteo::query()
            ->where('sorteo_id', $sorteoId)
            ->whereHas('ganadores')
            ->get()
            ->sortBy([
                fn (InstanciaSorteo $a, InstanciaSorteo $b): int => $a->esFinal() <=> $b->esFinal(),
                fn (InstanciaSorteo $a, InstanciaSorteo $b): int => self::fechaDeLaParte($a)?->getTimestamp() <=> self::fechaDeLaParte($b)?->getTimestamp(),
                fn (InstanciaSorteo $a, InstanciaSorteo $b): int => $a->id <=> $b->id,
            ]);
    }

    /**
     * Ganadores de la instancia agrupados por zona, de menor a mayor. Dentro de la zona, por posición del premio
     * y en el orden en que salieron.
     *
     * @return list<array{zona: int, ganadores: list<array{ticket: string, agencia: int, subagencia: int, localidad: string, venta: string, premio: string}>}>
     */
    private static function zonas(InstanciaSorteo $instancia): array
    {
        return $instancia->ganadores()
            ->with(['ticketPoceada', 'premioInstancia.premio'])
            ->orderBy('id')
            ->get()
            ->sortBy([
                fn (Ganador $a, Ganador $b): int => $a->premioInstancia->posicion <=> $b->premioInstancia->posicion,
                fn (Ganador $a, Ganador $b): int => $a->id <=> $b->id,
            ])
            ->groupBy(fn (Ganador $ganador): int => $ganador->ticketPoceada->zona)
            ->sortKeys()
            ->map(fn ($ganadores, int $zona): array => [
                'zona' => $zona,
                'ganadores' => $ganadores->map(fn (Ganador $ganador): array => [
                    'ticket' => self::numeroDeTicket($ganador->ticketPoceada->id_ticket),
                    'agencia' => $ganador->ticketPoceada->agencia,
                    'subagencia' => $ganador->ticketPoceada->subagencia,
                    'localidad' => (string) $ganador->ticketPoceada->localidad,
                    'venta' => $ganador->ticketPoceada->vendido_en->format('d/m/y H:i'),
                    'premio' => $ganador->premioInstancia->premio->nombre,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Número de sorteo de la Quiniela Poceada del día de la diaria: el de la mayoría de los tickets confirmados
     * de su fecha de venta, porque ese día también se venden algunos para la Poceada siguiente. La final reúne
     * varios números y no lleva ninguno.
     */
    private static function numeroDePoceada(InstanciaSorteo $instancia): ?int
    {
        if ($instancia->esFinal() || $instancia->fecha_venta === null) {
            return null;
        }

        return $instancia->sorteo->tickets()
            ->whereDate('fecha_venta', $instancia->fecha_venta->toDateString())
            ->whereHas('importLog', fn (Builder $carga) => $carga->where('status', ImportStatus::Completada))
            ->groupBy('nro_sorteo')
            ->orderByRaw('count(*) desc')
            ->orderBy('nro_sorteo')
            ->value('nro_sorteo');
    }

    /**
     * Los dos espacios de firma, en mayúsculas como el resto del extracto: el nombre cargado en el sorteo, que
     * puede faltar, y su cargo o, si no tiene, el cargo de siempre.
     *
     * @return list<array{nombre: string, cargo: string}>
     */
    private static function firmantes(Sorteo $sorteo): array
    {
        $firmantes = [];

        foreach (self::CARGOS_POR_DEFECTO as $indice => $cargoPorDefecto) {
            $numero = $indice + 1;
            $nombre = trim((string) $sorteo->{"firmante_{$numero}_nombre"});
            $cargo = trim((string) $sorteo->{"firmante_{$numero}_cargo"});

            $firmantes[] = [
                'nombre' => mb_strtoupper($nombre),
                'cargo' => mb_strtoupper($cargo !== '' ? $cargo : $cargoPorDefecto),
            ];
        }

        return $firmantes;
    }

    /**
     * Título de cada parte del extracto final, por ejemplo "DIARIA DEL LUNES 21/12/26" para la diaria de los
     * tickets vendidos ese día.
     */
    private static function tituloDeLaParte(InstanciaSorteo $instancia): string
    {
        $fecha = self::fechaDeLaParte($instancia);
        $tipo = $instancia->esFinal() ? 'FINAL' : 'DIARIA';

        return $fecha ? "{$tipo} DEL ".self::dia($fecha).' '.$fecha->format('d/m/y') : $tipo;
    }

    /**
     * Fecha que identifica a la parte: en una diaria, la de venta de sus tickets; en la final, que reúne
     * tickets de varios días, la del sorteo.
     */
    private static function fechaDeLaParte(InstanciaSorteo $instancia): ?CarbonInterface
    {
        return $instancia->esFinal() ? self::fechaDelSorteo($instancia) : ($instancia->fecha_venta ?? self::fechaDelSorteo($instancia));
    }

    /**
     * Día en que se sorteó la instancia; si no tiene fecha programada, la de venta.
     */
    private static function fechaDelSorteo(InstanciaSorteo $instancia): ?CarbonInterface
    {
        return $instancia->fecha_ejecucion ?? $instancia->fecha_venta;
    }

    private static function dia(CarbonInterface $fecha): string
    {
        return mb_strtoupper($fecha->copy()->locale('es')->isoFormat('dddd'));
    }

    /**
     * El número de ticket en grupos de tres cifras, como en el panel y las pantallas.
     */
    private static function numeroDeTicket(string $idTicket): string
    {
        return ctype_digit($idTicket) ? implode(' ', str_split($idTicket, 3)) : $idTicket;
    }
}
