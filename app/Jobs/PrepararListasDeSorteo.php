<?php

namespace App\Jobs;

use App\Actions\Participantes\PrepararListas;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrepararListasDeSorteo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public int $sorteoId, public ?int $instanciaId = null) {}

    public function handle(): void
    {
        PrepararListas::execute($this->sorteoId, $this->instanciaId);
    }
}
