<?php

namespace App\Console\Commands;

use App\Actions\Verificacion\VerificarAuditoria;
use App\Models\SorteoAudit;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Verifica sorteos realizados a partir de su auditoría (VerificarAuditoria). Solo lee: no modifica nada.
 * Termina con código 1 si alguna auditoría da DIFERENTE.
 */
class VerificarSorteo extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sorteo:verificar
                            {auditoria? : Id de la auditoría (sorteo_audits) a verificar}
                            {--instancia= : Verifica todas las auditorías de la instancia}
                            {--sorteo= : Verifica todas las auditorías del sorteo}';

    /**
     * @var string
     */
    protected $description = 'Verifica sorteos realizados a partir de su auditoría: recalcula la lista y la compara con lo registrado. Solo lee.';

    /** Memoria para leer los archivos de una promoción Poceada completa. */
    private const MEMORIA = '1G';

    public function handle(): int
    {
        $auditorias = $this->auditorias();

        if ($auditorias === null) {
            return self::INVALID;
        }

        if ($auditorias->isEmpty()) {
            $this->components->warn('No hay auditorías para verificar.');

            return self::SUCCESS;
        }

        $this->asegurarMemoria();

        $resultados = VerificarAuditoria::varias($auditorias);

        foreach ($resultados as $resultado) {
            $this->mostrar($resultado);
        }

        $this->resumen($resultados);

        return collect($resultados)->contains('resultado', VerificarAuditoria::DIFERENTE) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Las auditorías pedidas, en orden, o null si el pedido no es válido.
     *
     * @return Collection<int, SorteoAudit>|null
     */
    private function auditorias(): ?Collection
    {
        $auditoria = $this->argument('auditoria');
        $instancia = $this->option('instancia');
        $sorteo = $this->option('sorteo');
        $pedidos = array_filter([$auditoria, $instancia, $sorteo], fn (mixed $valor): bool => $valor !== null && $valor !== '');

        if (count($pedidos) !== 1) {
            $this->components->error('Indica una auditoría, o bien --instancia o --sorteo (solo uno de los tres).');

            return null;
        }

        $valor = reset($pedidos);

        if (! ctype_digit((string) $valor)) {
            $this->components->error("\"{$valor}\" no es un número de id.");

            return null;
        }

        $consulta = SorteoAudit::query()->orderBy('id');

        if ($auditoria !== null) {
            $encontrada = $consulta->whereKey((int) $auditoria)->get();

            if ($encontrada->isEmpty()) {
                $this->components->error("No existe la auditoría {$auditoria}.");

                return null;
            }

            return $encontrada;
        }

        return $instancia !== null
            ? $consulta->where('instancia_sorteo_id', (int) $instancia)->get()
            : $consulta->whereHas('instanciaSorteo', fn (Builder $query) => $query->where('sorteo_id', (int) $sorteo))->get();
    }

    /**
     * @param  array<string, mixed>  $resultado
     */
    private function mostrar(array $resultado): void
    {
        $this->newLine();
        $this->line(sprintf(
            '<options=bold>Auditoría %d</> · %s (instancia %d) · %s (sorteo %d) · realizada el %s',
            $resultado['auditoria_id'],
            $resultado['instancia'],
            $resultado['instancia_id'],
            $resultado['sorteo'],
            $resultado['sorteo_id'],
            $this->fecha($resultado['realizada_en']),
        ));
        $this->line(sprintf(
            'Ganador %s · índice %s · N = %d',
            $resultado['ganador'],
            $resultado['indice'] ?? 'sin registrar',
            $resultado['participantes'],
        ));

        $this->table(
            ['Comprobación', 'Resultado', 'Detalle'],
            array_map(fn (array $comprobacion): array => [
                $comprobacion['comprobacion'],
                $this->etiqueta($comprobacion['resultado']),
                wordwrap($comprobacion['detalle'], 90, "\n", true),
            ], $resultado['comprobaciones']),
        );

        foreach ($resultado['avisos'] as $aviso) {
            $this->line('  · '.$aviso);
        }

        $this->line('Resultado: '.$this->etiqueta($resultado['resultado']));
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function resumen(array $resultados): void
    {
        $this->newLine();
        $this->line('<options=bold>Resumen</>');
        $this->table(
            ['Auditoría', 'Instancia', 'Ganador', 'Resultado', 'Motivo'],
            array_map(fn (array $resultado): array => [
                $resultado['auditoria_id'].($resultado['anulada_en'] !== null ? ' (anulada)' : ''),
                $resultado['instancia'],
                $resultado['ganador'],
                $this->etiqueta($resultado['resultado']),
                wordwrap($resultado['motivo'], 70, "\n", true),
            ], $resultados),
        );

        $porResultado = collect($resultados)->countBy('resultado');

        $this->line(sprintf(
            '%d auditoría(s): %d OK, %d DIFERENTE, %d NO VERIFICABLE.',
            count($resultados),
            $porResultado->get(VerificarAuditoria::OK, 0),
            $porResultado->get(VerificarAuditoria::DIFERENTE, 0),
            $porResultado->get(VerificarAuditoria::NO_VERIFICABLE, 0),
        ));
    }

    private function etiqueta(string $resultado): string
    {
        return match ($resultado) {
            VerificarAuditoria::OK => '<fg=green>OK</>',
            VerificarAuditoria::DIFERENTE => '<fg=red;options=bold>DIFERENTE</>',
            default => '<fg=yellow>NO VERIFICABLE</>',
        };
    }

    private function fecha(?string $iso): string
    {
        return $iso === null ? 'sin fecha' : Carbon::parse($iso)->format('d/m/Y H:i:s');
    }

    /**
     * Recalcular la lista de una final lee los archivos de toda la promoción: sube el límite de memoria si es menor.
     */
    private function asegurarMemoria(): void
    {
        $limite = (string) ini_get('memory_limit');

        if ($limite !== '-1' && ini_parse_quantity($limite) < ini_parse_quantity(self::MEMORIA)) {
            ini_set('memory_limit', self::MEMORIA);
        }
    }
}
