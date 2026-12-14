<?php

namespace App\Console\Commands;

use App\Actions\Participantes\PrepararListas;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Actions\Sorteo\ExigirSinSorteoEnCurso;
use App\Actions\Sorteo\TurnoDeSorteo;
use App\Enums\InstanciaStatus;
use App\Models\InstanciaSorteo;
use App\Models\ParticipanteSorteo;
use App\Models\Sorteo;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Respaldo para cuando la cola no funciona: arma las listas de un sorteo Poceada en este mismo proceso, con la
 * misma acción que usa el trabajo PrepararListasDeSorteo (PrepararListas). Arma lo mismo que armaría la cola:
 * las listas desactualizadas de las instancias pendientes y sin ganadores o, con --instancia, esa instancia.
 * No arma nada mientras hay un sorteo en curso o un archivo en proceso o sin confirmar.
 */
class PrepararListasPoceada extends Command
{
    /**
     * @var string
     */
    protected $signature = 'poceada:preparar-listas
                            {sorteo : Id del sorteo de modalidad Estímulo Poceada}
                            {--instancia= : Arma solo esta instancia, aunque su lista esté al día}';

    /**
     * @var string
     */
    protected $description = 'Arma las listas de un sorteo Estímulo Poceada sin pasar por la cola (respaldo si la cola no funciona).';

    public function handle(): int
    {
        $sorteo = Sorteo::query()->find($this->argument('sorteo'));

        if ($sorteo === null) {
            $this->components->error("No existe el sorteo {$this->argument('sorteo')}.");

            return self::FAILURE;
        }

        if (! $sorteo->esPoceada()) {
            $this->components->error("El sorteo \"{$sorteo->nombre}\" no es de modalidad Estímulo Poceada.");

            return self::FAILURE;
        }

        $instanciaId = $this->instanciaPedida($sorteo);

        if ($instanciaId === false) {
            return self::FAILURE;
        }

        if (TurnoDeSorteo::enCurso($sorteo->id)) {
            $this->components->error(ExigirSinSorteoEnCurso::SORTEO_EN_CURSO);

            return self::FAILURE;
        }

        if (ArmarListaPoceada::hayArchivoSinTerminar($sorteo->id)) {
            $this->components->error('Hay un archivo de la Poceada en proceso o sin confirmar. Confírmalo o descártalo antes de preparar las listas.');

            return self::FAILURE;
        }

        $this->components->info('No hay un sorteo en curso. Las listas se arman en este proceso, sin la cola.');

        $inicio = now()->startOfSecond();
        $armadas = PrepararListas::execute($sorteo->id, $instanciaId);

        $instancias = InstanciaSorteo::query()
            ->where('sorteo_id', $sorteo->id)
            ->when(
                $instanciaId !== null,
                fn ($query) => $query->whereKey($instanciaId),
                fn ($query) => $query->where('estado', InstanciaStatus::Pendiente),
            )
            ->withExists('ganadores')
            ->orderBy('id')
            ->get();

        $this->informar($instancias, $inicio);

        $this->components->info(match ($armadas) {
            0 => 'No se armó ninguna lista.',
            1 => 'Se armó 1 lista.',
            default => "Se armaron {$armadas} listas.",
        });

        return $instancias->contains(fn (InstanciaSorteo $instancia): bool => $instancia->lista_error !== null) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * El id de --instancia, null si no se pidió, o false si no es una instancia del sorteo.
     */
    private function instanciaPedida(Sorteo $sorteo): int|false|null
    {
        $instancia = $this->option('instancia');

        if ($instancia === null || $instancia === '') {
            return null;
        }

        $esDelSorteo = ctype_digit((string) $instancia)
            && InstanciaSorteo::query()->whereKey((int) $instancia)->where('sorteo_id', $sorteo->id)->exists();

        if (! $esDelSorteo) {
            $this->components->error("La instancia {$instancia} no es del sorteo \"{$sorteo->nombre}\".");

            return false;
        }

        return (int) $instancia;
    }

    /**
     * Cómo quedó la lista de cada instancia y con cuántos tickets.
     *
     * @param  Collection<int, InstanciaSorteo>  $instancias
     */
    private function informar(Collection $instancias, Carbon $inicio): void
    {
        if ($instancias->isEmpty()) {
            $this->components->warn('El sorteo no tiene instancias pendientes.');

            return;
        }

        $tickets = ParticipanteSorteo::query()
            ->whereIn('instancia_sorteo_id', $instancias->modelKeys())
            ->selectRaw('instancia_sorteo_id, count(*) as tickets')
            ->groupBy('instancia_sorteo_id')
            ->pluck('tickets', 'instancia_sorteo_id');

        $this->table(
            ['Instancia', 'Tipo', 'Fecha de venta', 'Lista', 'Tickets'],
            $instancias->map(fn (InstanciaSorteo $instancia): array => [
                "{$instancia->nombre} ({$instancia->id})",
                $instancia->tipo?->label() ?? '-',
                $instancia->fecha_venta?->format('d/m/Y') ?? ($instancia->esFinal() ? 'las de las diarias' : '-'),
                wordwrap($this->estadoDeLaLista($instancia, $inicio), 60, "\n", true),
                number_format((int) $tickets->get($instancia->id, 0), 0, ',', '.'),
            ])->all(),
        );
    }

    private function estadoDeLaLista(InstanciaSorteo $instancia, Carbon $inicio): string
    {
        if ($instancia->lista_error !== null) {
            return $instancia->lista_error;
        }

        if ($instancia->estado === InstanciaStatus::Finalizada) {
            return ArmarListaPoceada::INSTANCIA_FINALIZADA;
        }

        if ($instancia->ganadores_exists) {
            return ArmarListaPoceada::INSTANCIA_CON_GANADORES;
        }

        if ($instancia->tieneListaPoceadaArmada()) {
            return ($instancia->lista_armada_en->gte($inicio) ? 'Armada ahora' : 'Al día, armada el '.$instancia->lista_armada_en->format('d/m/Y H:i:s')).'.';
        }

        if ($instancia->esFinal() && ArmarListaPoceada::diariasPendientes($instancia->sorteo_id)->exists()) {
            return 'Sin armar: se arma cuando no quedan diarias pendientes.';
        }

        return 'Sin armar.';
    }
}
