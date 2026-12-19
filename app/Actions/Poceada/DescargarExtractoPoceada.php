<?php

namespace App\Actions\Poceada;

use App\Actions\Action;
use App\Enums\DisenoExtracto;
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
     * El PDF de los datos de un extracto, con la vista de su diseño. Las tipografías propias y sus métricas
     * vienen con el código, en resources/fonts: no hace falta que el servidor pueda escribir en ninguna carpeta.
     *
     * @param  array{diseno: DisenoExtracto, dia: string|null, fecha: string|null, hora: string|null, numero: int|null, titulo: string, secciones: list<array<string, mixed>>, firmantes: list<array{nombre: string, cargo: string}>}  $extracto
     */
    public static function documento(array $extracto): DocumentoPdf
    {
        $logos = array_map(fn (string $logo): string => public_path($logo), self::LOGOS);

        $documento = Pdf::setPaper('a4', 'portrait');
        $documento->setOption('fontDir', resource_path('fonts'));
        $documento->getDomPDF()->getFontMetrics()->loadFontFamilies();

        return $documento->loadView($extracto['diseno']->vista(), [...$extracto, 'logos' => $logos]);
    }
}
