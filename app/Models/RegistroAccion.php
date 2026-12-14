<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Acción del panel que cambia resultados o listas ya armadas, registrada en la base: quién la hizo,
 * cuándo, sobre qué sorteo e instancia, con qué motivo y el detalle de lo que cambió.
 */
class RegistroAccion extends Model
{
    public const RESETEO_DE_GANADORES = 'reseteo_de_ganadores';

    public const CIERRE_DE_INSTANCIA = 'cierre_de_instancia';

    public const PREMIO_QUITADO = 'premio_quitado';

    public const DIARIA_ELIMINADA = 'diaria_eliminada';

    protected $table = 'registro_acciones';

    protected $fillable = [
        'tipo',
        'user_id',
        'sorteo_id',
        'instancia_sorteo_id',
        'motivo',
        'detalle',
    ];

    protected function casts(): array
    {
        return [
            'detalle' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sorteo(): BelongsTo
    {
        return $this->belongsTo(Sorteo::class);
    }

    public function instanciaSorteo(): BelongsTo
    {
        return $this->belongsTo(InstanciaSorteo::class);
    }

    /**
     * Auditorías que esta acción anuló (solo un reseteo de ganadores anula auditorías).
     */
    public function auditoriasAnuladas(): HasMany
    {
        return $this->hasMany(SorteoAudit::class, 'anulada_por_accion_id');
    }
}
