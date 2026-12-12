<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketPoceada extends Model
{
    const UPDATED_AT = null;

    protected $table = 'tickets_poceada';

    protected $fillable = [
        'sorteo_id',
        'import_log_id',
        'id_ticket',
        'fecha_venta',
        'vendido_en',
        'zona',
        'agencia',
        'subagencia',
        'terminal',
        'nro_sorteo',
        'id_transaccion',
        'importe_centavos',
        'cantidad_apuestas',
        'estado',
        'linea',
    ];

    protected $casts = [
        'fecha_venta' => 'date',
        'vendido_en' => 'datetime',
        'zona' => 'integer',
        'agencia' => 'integer',
        'subagencia' => 'integer',
        'nro_sorteo' => 'integer',
        'importe_centavos' => 'integer',
        'cantidad_apuestas' => 'integer',
        'linea' => 'integer',
    ];

    /**
     * @return BelongsTo<Sorteo, $this>
     */
    public function sorteo(): BelongsTo
    {
        return $this->belongsTo(Sorteo::class);
    }

    /**
     * @return BelongsTo<ImportLog, $this>
     */
    public function importLog(): BelongsTo
    {
        return $this->belongsTo(ImportLog::class);
    }

    /**
     * Punto de venta legible, por ejemplo "Zona 1 · Agencia 002 · Subagencia 04".
     */
    public function puntoDeVenta(): string
    {
        return sprintf('Zona %d · Agencia %03d · Subagencia %02d', $this->zona, $this->agencia, $this->subagencia);
    }
}
