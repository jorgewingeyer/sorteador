<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SorteoAudit extends Model
{
    protected $table = 'sorteo_audits';

    protected $fillable = [
        'instancia_sorteo_id',
        'winning_carton_number',
        'participants_pool_size',
        'execution_time_ms',
        'user_id',
        'snapshot_data',
        'anulada_en',
        'anulada_por_accion_id',
    ];

    protected $casts = [
        'snapshot_data' => 'array',
        'anulada_en' => 'datetime',
    ];

    /**
     * Si un reseteo de ganadores anuló este sorteo. La auditoría se conserva igual.
     */
    public function estaAnulada(): bool
    {
        return $this->anulada_en !== null;
    }

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(RegistroAccion::class, 'anulada_por_accion_id');
    }

    public function instanciaSorteo(): BelongsTo
    {
        return $this->belongsTo(InstanciaSorteo::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
