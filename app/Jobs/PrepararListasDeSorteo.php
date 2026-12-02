<?php

namespace App\Jobs;

use App\Actions\Participantes\PrepararListas;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrepararListasDeSorteo implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $sorteoId) {}

    public function handle(): void
    {
        PrepararListas::execute($this->sorteoId);
    }
}
