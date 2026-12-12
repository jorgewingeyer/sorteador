import { describe, expect, it } from 'vitest';
import { fechaDeVenta } from './ticket-poceada';

describe('ticket de la Poceada', () => {
    it('formats the sale date in Argentine time as d/m/Y H:i', () => {
        expect(fechaDeVenta('2026-12-21T13:05:00.000000Z')).toBe(
            '21/12/2026 10:05',
        );
    });
});
