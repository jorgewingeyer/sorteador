<?php

namespace App\Jobs;

use App\Actions\Participantes\PrepararListas;
use App\Actions\Poceada\ArmarListaPoceada;
use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Prepara las listas del sorteo en la cola (PrepararListas).
 *
 * Mientras uno espera en la cola, otro igual (mismo sorteo e instancia) no se encola: varios pedidos
 * seguidos no suman trabajos. El candado se suelta al empezar a procesarlo, así un pedido que llega
 * durante el armado (por ejemplo, al confirmar otro archivo) sí se encola, y se vence a los
 * SEGUNDOS_DE_CANDADO por si el trabajo se perdiera.
 *
 * Si falla en todos sus intentos, las listas Poceada que esperaba armar quedan con el motivo en
 * lista_error: el panel deja de mostrarlas "preparándose" y ofrece "Preparar lista".
 */
class PrepararListasDeSorteo implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const SEGUNDOS_DE_CANDADO = 900;

    public int $timeout = 600;

    public int $tries = 3;

    /**
     * Segundos de espera antes del segundo y del tercer intento.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 60];

    public int $uniqueFor = self::SEGUNDOS_DE_CANDADO;

    public function __construct(public int $sorteoId, public ?int $instanciaId = null) {}

    public function uniqueId(): string
    {
        return "{$this->sorteoId}:".($this->instanciaId ?? 'todas');
    }

    public function handle(): void
    {
        PrepararListas::execute($this->sorteoId, $this->instanciaId);
    }

    public function failed(?Throwable $exception): void
    {
        if (! Sorteo::query()->find($this->sorteoId)?->esPoceada()) {
            return;
        }

        InstanciaSorteo::query()
            ->where('sorteo_id', $this->sorteoId)
            ->when($this->instanciaId !== null, fn ($query) => $query->whereKey($this->instanciaId))
            ->where('estado', InstanciaStatus::Pendiente)
            ->whereDoesntHave('ganadores')
            ->whereNull('lista_error')
            ->where(fn ($desactualizada) => $desactualizada->whereNull('lista_armada_en')
                ->orWhere(fn ($final) => $final->where('tipo', TipoInstancia::Final)->whereNull('lista_fechas_de_venta')))
            ->update(['lista_error' => ArmarListaPoceada::LISTA_FALLIDA.' '.ArmarListaPoceada::REINTENTAR]);
    }
}
