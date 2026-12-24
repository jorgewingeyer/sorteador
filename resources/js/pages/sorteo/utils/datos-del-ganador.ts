import type { GanadorDeInstancia } from '@/types/sorteo';
import { fechaDeVenta } from './ticket-poceada';

const numero = (valor: number) =>
    valor.toLocaleString('es-AR', { useGrouping: 'always' });

/** Datos para ubicar al ganador en la lista sorteada y en el archivo de ventas. */
export function datosDelGanador({
    datos_del_sorteo: datos,
    ticket_poceada: ticket,
}: Pick<GanadorDeInstancia, 'datos_del_sorteo' | 'ticket_poceada'>): {
    nombre: string;
    valor: string;
}[] {
    const filas: { nombre: string; valor: string }[] = [];

    if (datos) {
        filas.push({
            nombre: 'Posición sorteada',
            valor: `${numero(datos.posicion)} de ${numero(datos.participantes)}`,
        });
    }

    if (datos?.lista) {
        filas.push(
            { nombre: 'Id en la lista', valor: numero(datos.lista.id) },
            {
                nombre: 'Rango de la lista',
                valor: `${numero(datos.lista.desde)} a ${numero(datos.lista.hasta)}`,
            },
        );
    }

    if (ticket) {
        const archivo = ticket.import_log
            ? ` (${ticket.import_log.file_name}, cargado el ${fechaDeVenta(ticket.import_log.created_at)})`
            : '';
        filas.push({
            nombre: 'Línea en el archivo',
            valor: `${numero(ticket.linea)}${archivo}`,
        });
    }

    return filas;
}
