import type { EstadoDeTicketsPoceada } from '@/types/sorteo';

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
