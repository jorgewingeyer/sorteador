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
        'lista_fechas_de_venta',
    ];

    protected $casts = [
        'fecha_ejecucion' => 'datetime',
        'estado' => InstanciaStatus::class,
        'tipo' => TipoInstancia::class,
        'fecha_venta' => 'date',
        'lista_armada_en' => 'datetime',
        'lista_fechas_de_venta' => 'array',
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

    /**
     * Si la lista de Poceada está armada y al día. La de la final, además, guarda las fechas de venta con
     * que se armó: una final armada antes de guardarlas se vuelve a armar.
     */
    public function tieneListaPoceadaArmada(): bool
    {
        return $this->lista_armada_en !== null && (! $this->esFinal() || $this->lista_fechas_de_venta !== null);
    }

    /**
     * Si la lista de Poceada hay que armarla: no está al día o su último armado falló.
     */
    public function necesitaArmarListaPoceada(): bool
    {
        return ! $this->tieneListaPoceadaArmada() || $this->lista_error !== null;
    }

    public function participantesSorteo(): HasMany
    {
        return $this->hasMany(ParticipanteSorteo::class);
    }

    public function ganadores(): HasMany
    {
        return $this->hasMany(Ganador::class);
    }

    /**
     * Auditorías de los sorteos de la instancia. Se conservan aunque se reseteen los ganadores.
     */
    public function auditorias(): HasMany
    {
        return $this->hasMany(SorteoAudit::class);
    }

    // Relación directa a los premios asignados a esta instancia (via pivot model)
    public function premiosInstancia(): HasMany
    {
        return $this->hasMany(PremioInstancia::class);
    }
}
