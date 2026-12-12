export type Modalidad = 'padron' | 'poceada';

export interface TextosDelGanador {
    titulo: string;
    etiqueta: string;
    palabra: string;
    plural: string;
}

/** Textos que la pantalla muestra para el ganador, según se sortee un cartón del padrón o un ticket. */
export function textosDelGanador(
    modalidad: Modalidad = 'padron',
): TextosDelGanador {
    return modalidad === 'poceada'
        ? {
              titulo: '¡Ticket ganador!',
              etiqueta: 'Número de ticket',
              palabra: 'ticket',
              plural: 'tickets',
          }
        : {
              titulo: '¡Cartón ganador!',
              etiqueta: 'Número de cartón',
              palabra: 'cartón',
              plural: 'cartones',
          };
}
