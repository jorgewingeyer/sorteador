<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Illuminate\Http\Response;

/**
 * DescargarExtractoPoceada
 *
 * Genera el extracto de ganadores de Estímulo Poceada en PDF (A4 vertical) para descargarlo.
 */
abstract class DescargarExtractoPoceada extends Action
{
    /**
     * Logos del encabezado, de izquierda a derecha, en la carpeta public.
     */
    public const LOGOS = ['logo-quiniela.png', 'logo-sorteos-estimulo.png', 'logo-loteria.png'];

    public static function execute(InstanciaSorteo $instancia): Response
    {
        $extracto = ExtractoPoceada::execute($instancia);

        return self::documento($extracto)->download($extracto['archivo']);
    }

    /**
     * El extracto final del sorteo, tenga final o no.
     */
    public static function extractoFinal(Sorteo $sorteo): Response
    {
        $extracto = ExtractoPoceada::final($sorteo);

        return self::documento($extracto)->download($extracto['archivo']);
    }

    /**
     * El PDF de los datos de un extracto.
     *
     * @param  array{dia: string|null, fecha: string|null, titulo: string, secciones: list<array<string, mixed>>, firmantes: list<array{nombre: string, cargo: string}>}  $extracto
     */
    public static function documento(array $extracto): DocumentoPdf
    {
        $logos = array_map(fn (string $logo): string => public_path($logo), self::LOGOS);

        return Pdf::loadView('pdf.extracto-poceada', [...$extracto, 'logos' => $logos])->setPaper('a4', 'portrait');
    }
}
