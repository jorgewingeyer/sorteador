import type { TicketPoceada } from '@/types/sorteo';

/** Igual que `TicketPoceada::puntoDeVenta()` del servidor. */
export function puntoDeVenta(ticket: TicketPoceada): string {
    return `Zona ${ticket.zona} · Agencia ${String(ticket.agencia).padStart(3, '0')} · Subagencia ${String(ticket.subagencia).padStart(2, '0')}`;
}

/** Fecha y hora de venta como d/m/Y H:i, en hora de Argentina. */
export function fechaDeVenta(vendidoEn: string): string {
    const partes = Object.fromEntries(
        new Intl.DateTimeFormat('es-AR', {
            timeZone: 'America/Argentina/Buenos_Aires',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date(vendidoEn))
            .map((parte) => [parte.type, parte.value]),
    );

    return `${partes.day}/${partes.month}/${partes.year} ${partes.hour}:${partes.minute}`;
}
