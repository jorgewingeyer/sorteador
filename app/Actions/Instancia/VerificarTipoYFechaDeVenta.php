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

    /**
     * Verifica, con el sorteo ya bloqueado, que haya una sola final y que la fecha de venta no se repita.
     *
     * @throws ValidationException
     */
    public static function execute(Sorteo $sorteo, ?TipoInstancia $tipo, ?string $fechaVenta, ?int $instanciaId = null): void
    {
        $otras = $sorteo->instancias()->when($instanciaId, fn ($query, $id) => $query->whereKeyNot($id));

        if ($tipo === TipoInstancia::Final && (clone $otras)->where('tipo', TipoInstancia::Final)->exists()) {
            throw ValidationException::withMessages(['tipo' => [self::UNA_SOLA_FINAL]]);
        }

        if ($tipo === TipoInstancia::Diaria && $fechaVenta !== null && (clone $otras)->whereDate('fecha_venta', $fechaVenta)->exists()) {
            throw ValidationException::withMessages(['fecha_venta' => [self::FECHA_REPETIDA]]);
        }
    }
}
