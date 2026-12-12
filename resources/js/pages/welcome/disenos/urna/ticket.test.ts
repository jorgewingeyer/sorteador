import { describe, expect, it } from 'vitest';
import { medidasDelTicket } from './ticket';

describe('medidasDelTicket', () => {
    it('keeps the approved size of a five-digit ticket', () => {
        expect(medidasDelTicket(860, 248.4, 1)).toEqual({
            w: 1500,
            h: 780,
            escala: 1,
        });
    });

    it('keeps the approved size of an 18-digit ticket', () => {
        expect(medidasDelTicket(1800, 248.4, 2)).toEqual({
            w: 2220,
            h: 1154,
            escala: 1,
        });
    });

    it('bounds the canvas of a very long code and keeps the text inside', () => {
        const anchoDelTexto = 29000;
        const altoDeRenglon = 248.4;
        const { w, h, escala } = medidasDelTicket(
            anchoDelTexto,
            altoDeRenglon,
            1,
        );

        expect(w).toBeLessThanOrEqual(6000);
        expect(h).toBeLessThanOrEqual(1250);
        expect(escala).toBeLessThan(1);
        expect(anchoDelTexto * escala + 420).toBeLessThanOrEqual(w);
        expect(200 + 300 + altoDeRenglon * escala).toBeLessThanOrEqual(h);
    });
});
