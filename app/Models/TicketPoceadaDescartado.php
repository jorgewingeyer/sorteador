<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ticket de Estímulo Poceada descartado al confirmar su carga: la diaria de su fecha de venta ya se había
 * sorteado y quien confirmó eligió descartarlo. Guarda los mismos datos que TicketPoceada; no participa en
 * ningún sorteo ni cuenta como cargado.
 */
class TicketPoceadaDescartado extends Model
{
    const UPDATED_AT = null;

    protected $table = 'tickets_poceada_descartados';

    /**
     * Columnas que se copian desde tickets_poceada al descartar.
     *
     * @var list<string>
     */
    public const COLUMNAS = [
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
        'created_at',
        'localidad',
    ];

    protected $guarded = ['id'];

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
     * @return BelongsTo<ImportLog, $this>
     */
    public function importLog(): BelongsTo
    {
        return $this->belongsTo(ImportLog::class);
    }
}
