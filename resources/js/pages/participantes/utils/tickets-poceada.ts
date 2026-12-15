import type { DondeJuegaTicket, EstadoDeTicketsPoceada } from '@/types/sorteo';
import type { Tono } from '../../sorteo/utils/pasos';

const numero = (valor: number) => valor.toLocaleString('es-AR');

/** Los estados que se pueden listar, en el orden del filtro. */
export const ESTADOS_DE_TICKETS: {
    valor: EstadoDeTicketsPoceada;
    etiqueta: string;
}[] = [
    { valor: 'incorporados', etiqueta: 'Incorporados' },
    { valor: 'por_confirmar', etiqueta: 'De archivos por confirmar' },
    { valor: 'descartados', etiqueta: 'Descartados al confirmar' },
];

/** "$ 1.234,50", a partir del importe en centavos. */
export function importeTexto(centavos: number): string {
    return (centavos / 100).toLocaleString('es-AR', {
        style: 'currency',
        currency: 'ARS',
    });
}

/** "1 apuesta", "3 apuestas". */
export function apuestasTexto(cantidad: number): string {
    return `${numero(cantidad)} ${cantidad === 1 ? 'apuesta' : 'apuestas'}`;
}

/** Cuántos tickets muestra el listado, en palabras: "1.234 tickets incorporados". */
export function totalDelListado(
    estado: EstadoDeTicketsPoceada,
    total: number,
): string {
    const uno = total === 1;

    switch (estado) {
        case 'incorporados':
            return `${numero(total)} ${uno ? 'ticket incorporado' : 'tickets incorporados'}`;
        case 'por_confirmar':
            return `${numero(total)} ${uno ? 'ticket' : 'tickets'} de archivos por confirmar`;
        case 'descartados':
            return `${numero(total)} ${uno ? 'ticket descartado' : 'tickets descartados'} al confirmar`;
    }
}

/** Qué significa cada estado, debajo del filtro. */
export function explicacionDelEstado(estado: EstadoDeTicketsPoceada): string {
    switch (estado) {
        case 'incorporados':
            return 'Tickets de los archivos confirmados. Participan según su fecha de venta.';
        case 'por_confirmar':
            return 'Tickets de un archivo que todavía no se confirmó: no participan hasta confirmarlo.';
        case 'descartados':
            return 'Tickets descartados al confirmar su archivo porque la diaria de su fecha de venta ya se había sorteado. No participan en ningún sorteo.';
    }
}

/** Dónde juega un ticket: lo principal, el motivo cuando hace falta y el tono con que se muestra. */
export function dondeJuegaTexto(donde: {
    tipo: DondeJuegaTicket;
    diaria: string | null;
}): { texto: string; detalle: string | null; tono: Tono } {
    switch (donde.tipo) {
        case 'diaria_y_final':
            return {
                texto: `${donde.diaria ?? 'Su diaria'} y la final`,
                detalle: null,
                tono: 'listo',
            };
        case 'solo_final_por_llegar_tarde':
            return {
                texto: 'Solo la final',
                detalle: 'Llegó después del sorteo de su diaria',
                tono: 'listo',
            };
        case 'solo_final_dia_adicional':
            return {
                texto: 'Solo la final',
                detalle: 'Día adicional de la final',
                tono: 'listo',
            };
        case 'a_elegir_al_confirmar':
            return {
                texto: 'Se elige al confirmar',
                detalle: `${donde.diaria ?? 'Su diaria'} ya se sorteó: solo la final o se descarta`,
                tono: 'falta',
            };
        case 'sin_diaria':
            return {
                texto: 'En ningún sorteo',
                detalle: 'No hay diaria para ese día',
                tono: 'falta',
            };
        case 'fuera_de_promocion':
            return {
                texto: 'En ningún sorteo',
                detalle: 'Fuera de las fechas de la promoción',
                tono: 'falta',
            };
    }
}
