<?php

namespace App\Enums;

/**
 * Qué falta para sortear una instancia, de lo más a lo menos urgente.
 */
enum PasoInstancia: string
{
    case SinPadron = 'sin_padron';
    case PadronProcesando = 'padron_procesando';
    case PadronIncompleto = 'padron_incompleto';
    case SinPremios = 'sin_premios';
    case SinLista = 'sin_lista';
    case ListaVieja = 'lista_vieja';
    case SorteoInactivo = 'sorteo_inactivo';
    case Lista = 'lista';
    case Programada = 'programada';
    case Finalizada = 'finalizada';
}
