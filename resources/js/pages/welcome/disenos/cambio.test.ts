import { describe, expect, it } from 'vitest';
import { puedeCambiarDiseno, puedeRearmarPorCifras } from './cambio';

describe('puedeCambiarDiseno', () => {
    it('applies a change from the panel only while the screen is at rest', () => {
        expect(puedeCambiarDiseno('inicio', 'consulta')).toBe(true);
        expect(puedeCambiarDiseno('sorteando', 'consulta')).toBe(false);
        expect(puedeCambiarDiseno('ganador', 'consulta')).toBe(false);
    });

    it('applies it when the winner closes or right before the next draw', () => {
        expect(puedeCambiarDiseno('ganador', 'al-cerrar-ganador')).toBe(true);
        expect(puedeCambiarDiseno('ganador', 'antes-de-sortear')).toBe(true);
        expect(puedeCambiarDiseno('inicio', 'antes-de-sortear')).toBe(true);
    });
});

describe('puedeRearmarPorCifras', () => {
    it('rebuilds the scene for a new carton length while it is at rest', () => {
        expect(
            puedeRearmarPorCifras({ enSorteo: false, revelada: false }),
        ).toBe(true);
    });

    it('keeps the winner and the draw in progress on screen', () => {
        expect(puedeRearmarPorCifras({ enSorteo: false, revelada: true })).toBe(
            false,
        );
        expect(puedeRearmarPorCifras({ enSorteo: true, revelada: false })).toBe(
            false,
        );
    });
});
