import { describe, expect, it } from 'vitest';
import { duracionDeLaRevelacion, pasoEntreCifras } from './ritmo';

describe('ritmo de la revelación de luces', () => {
    it('spaces digits by 140 ms, less when the number is long', () => {
        expect(pasoEntreCifras(5)).toBe(140);
        expect(pasoEntreCifras(18)).toBe(50);
    });

    it('waits for the last light to land, never less than 2.4 s', () => {
        expect(duracionDeLaRevelacion(1)).toBe(2400);
        expect(duracionDeLaRevelacion(18)).toBe(17 * 50 + 320 + 1300);
    });

    it('keeps every length within the 4 s limit', () => {
        for (let cifras = 1; cifras <= 18; cifras++)
            expect(duracionDeLaRevelacion(cifras)).toBeLessThanOrEqual(4000);
    });
});
