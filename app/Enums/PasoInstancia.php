<?php

namespace App\Enums;

/**
 * Qué falta para sortear una instancia, de lo más a lo menos urgente.
 *
 * Las diarias pendientes van después de programada: la final solo espera, no hay nada que hacer en ella.
 */
enum PasoInstancia: string
{
    case SinPadron = 'sin_padron';
    case PadronProcesando = 'padron_procesando';
    case ArchivoPorConfirmar = 'archivo_por_confirmar';
    case PadronIncompleto = 'padron_incompleto';
    case SinPremios = 'sin_premios';
    case SinLista = 'sin_lista';
    case SinTickets = 'sin_tickets';
    case PorCerrar = 'por_cerrar';
    case ListaVieja = 'lista_vieja';
    case SorteoInactivo = 'sorteo_inactivo';
    case Lista = 'lista';
    case Programada = 'programada';
    case DiariasPendientes = 'diarias_pendientes';
    case Finalizada = 'finalizada';
}
