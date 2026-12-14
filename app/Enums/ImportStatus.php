<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Procesando = 'procesando';
    case Completada = 'completada';
    case Fallida = 'fallida';
    case PorConfirmar = 'por_confirmar';
    case Descartada = 'descartada';
}
