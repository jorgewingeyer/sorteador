<?php

namespace App\Models;

use Database\Factories\AgenciaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Punto de venta del catálogo de agencias de la Lotería (servicio LoteriaAgenciasGet). La agencia y la
 * subagencia lo identifican; la subagencia 0 es la agencia misma. La zona es la que informa el servicio,
 * que puede no coincidir con la del ticket: los tickets se cruzan solo por agencia y subagencia.
 */
class Agencia extends Model
{
    /** @use HasFactory<AgenciaFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'agencias';

    protected $fillable = [
        'agencia',
        'subagencia',
        'zona',
        'localidad',
        'estado',
        'sincronizada_en',
    ];

    protected $casts = [
        'agencia' => 'integer',
        'subagencia' => 'integer',
        'zona' => 'integer',
        'sincronizada_en' => 'datetime',
    ];

    /**
     * Localidad de cada punto de venta del catálogo, por agencia y subagencia.
     *
     * @return array<int, array<int, string>>
     */
    public static function localidades(): array
    {
        $localidades = [];

        foreach (self::query()->toBase()->get(['agencia', 'subagencia', 'localidad']) as $fila) {
            $localidades[(int) $fila->agencia][(int) $fila->subagencia] = $fila->localidad;
        }

        return $localidades;
    }
}
