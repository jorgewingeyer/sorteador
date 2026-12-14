<?php

namespace App\Models;

use App\Enums\DisenoPantalla;
use Database\Factories\AjustesPantallaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes de la pantalla pública que se eligen en el panel. Hay una sola fila.
 *
 * @property DisenoPantalla $diseno
 * @property bool $sonido
 */
class AjustesPantalla extends Model
{
    /** @use HasFactory<AjustesPantallaFactory> */
    use HasFactory;

    protected $table = 'ajustes_pantalla';

    protected $fillable = ['diseno', 'sonido'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'diseno' => DisenoPantalla::class,
            'sonido' => 'boolean',
        ];
    }

    /**
     * Los ajustes guardados o, si nunca se guardaron, los predeterminados sin guardarlos.
     */
    public static function actuales(): self
    {
        return self::query()->first() ?? new self(['diseno' => DisenoPantalla::Clasico, 'sonido' => true]);
    }
}
