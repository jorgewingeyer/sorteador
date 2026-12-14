<?php

namespace App\Actions\Instancia;

use App\Actions\Action;
use App\Enums\TipoInstancia;
use App\Models\Sorteo;
use Illuminate\Validation\ValidationException;

abstract class VerificarTipoYFechaDeVenta extends Action
{
    public const UNA_SOLA_FINAL = 'Solo puede haber una instancia final.';

    public const FECHA_REPETIDA = 'Ya hay otra diaria con esa fecha de venta.';

    public const FECHA_DE_LA_FINAL = 'La final ya suma las ventas de ese día.';

    public const DIARIAS_CERRADAS = 'La final ya tiene ganadores: ya no se pueden agregar ni cambiar diarias.';

    /**
     * Verifica, con el sorteo ya bloqueado, que haya una sola final, que la fecha de venta no se repita
     * (entre las diarias ni con el día adicional de la final) y que no se agregue ni cambie una diaria con
     * la final ya sorteada: su lista se armó con las fechas de venta de ese momento, que quedan en su
     * auditoría. La fecha de venta de la final es opcional.
     *
     * @throws ValidationException
     */
    public static function execute(Sorteo $sorteo, ?TipoInstancia $tipo, ?string $fechaVenta, ?int $instanciaId = null): void
    {
        $otras = $sorteo->instancias()->when($instanciaId, fn ($query, $id) => $query->whereKeyNot($id));

        if ($tipo === TipoInstancia::Final && (clone $otras)->where('tipo', TipoInstancia::Final)->exists()) {
            throw ValidationException::withMessages(['tipo' => [self::UNA_SOLA_FINAL]]);
        }

        if ($tipo === TipoInstancia::Diaria && (clone $otras)->where('tipo', TipoInstancia::Final)->whereHas('ganadores')->exists()) {
            throw ValidationException::withMessages(['error' => [self::DIARIAS_CERRADAS]]);
        }

        $ocupada = $fechaVenta === null ? null : (clone $otras)->whereDate('fecha_venta', $fechaVenta)->first();

        if ($tipo !== null && $ocupada !== null) {
            throw ValidationException::withMessages(['fecha_venta' => [self::mensajeDeFechaOcupada($ocupada->tipo)]]);
        }
    }

    /**
     * Por qué una fecha de venta ya está tomada, según qué instancia la tiene.
     */
    public static function mensajeDeFechaOcupada(?TipoInstancia $tipoDeLaQueLaTiene): string
    {
        return $tipoDeLaQueLaTiene === TipoInstancia::Final ? self::FECHA_DE_LA_FINAL : self::FECHA_REPETIDA;
    }
}
