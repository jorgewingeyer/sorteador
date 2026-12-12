<?php

namespace App\Models;

use App\Enums\InstanciaStatus;
use App\Enums\TipoInstancia;
use App\Jobs\PrepararListasDeSorteo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class InstanciaSorteo extends Model
{
    protected $table = 'instancias_sorteo';

    protected $fillable = [
        'sorteo_id',
        'nombre',
        'fecha_ejecucion',
        'estado',
        'import_log_id',
        'tipo',
        'fecha_venta',
        'lista_armada_en',
        'lista_error',
    ];

    protected $casts = [
        'fecha_ejecucion' => 'datetime',
        'estado' => InstanciaStatus::class,
        'tipo' => TipoInstancia::class,
        'fecha_venta' => 'date',
        'lista_armada_en' => 'datetime',
    ];

    /**
     * Cuando una instancia de Poceada finaliza, se arman las listas que estaban esperando: al terminar la
     * última diaria, la de la final. El trabajo se encola después de confirmarse la transacción del sorteo
     * y, si no se puede encolar, el error se registra sin propagarse: el sorteo ya quedó grabado y no debe
     * parecer fallido. La lista se puede preparar después con el botón de la instancia.
     */
    protected static function booted(): void
    {
        static::updated(function (InstanciaSorteo $instancia): void {
            if (! $instancia->wasChanged('estado') || $instancia->estado !== InstanciaStatus::Finalizada || ! $instancia->sorteo->esPoceada()) {
                return;
            }

            $sorteoId = $instancia->sorteo_id;

            DB::afterCommit(fn () => rescue(fn () => Bus::dispatch(new PrepararListasDeSorteo($sorteoId)), report: true));
        });
    }

    public function sorteo(): BelongsTo
    {
        return $this->belongsTo(Sorteo::class);
    }

    public function esFinal(): bool
    {
        return $this->tipo === TipoInstancia::Final;
    }

    public function participantesSorteo(): HasMany
    {
        return $this->hasMany(ParticipanteSorteo::class);
    }

    public function ganadores(): HasMany
    {
        return $this->hasMany(Ganador::class);
    }

    // Relación directa a los premios asignados a esta instancia (via pivot model)
    public function premiosInstancia(): HasMany
    {
        return $this->hasMany(PremioInstancia::class);
    }
}
