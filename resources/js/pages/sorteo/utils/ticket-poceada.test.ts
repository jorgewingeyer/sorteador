import type { TicketPoceada } from '@/types/sorteo';
import { describe, expect, it } from 'vitest';
import { fechaDeVenta, puntoDeVenta } from './ticket-poceada';

const ticket: TicketPoceada = {
    id_ticket: '000000000000000777',
    zona: 1,
    agencia: 2,
    subagencia: 4,
    terminal: '000000000001',
    vendido_en: '2026-12-21T13:05:00.000000Z',
    importe_centavos: 150000,
};

describe('ticket de la Poceada', () => {
    it('formats the point of sale like the screen does', () => {
        expect(puntoDeVenta(ticket)).toBe(
            'Zona 1 · Agencia 002 · Subagencia 04',
        );
    });

    it('formats the sale date in Argentine time as d/m/Y H:i', () => {
        expect(fechaDeVenta(ticket.vendido_en)).toBe('21/12/2026 10:05');
    });
});
