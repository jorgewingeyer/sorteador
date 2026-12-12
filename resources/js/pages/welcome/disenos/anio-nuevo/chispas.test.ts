import { describe, expect, it } from 'vitest';
import { brilloDeChispa } from './chispas';

describe('brilloDeChispa', () => {
    it('starts bright and fades out', () => {
        expect(brilloDeChispa(1, 1, 'chispa', 1)).toBeCloseTo(2.3);
        expect(brilloDeChispa(0.5, 1, 'estela', 0)).toBeCloseTo(0.55);
        expect(brilloDeChispa(0, 1, 'chispa', 1)).toBe(0);
    });

    it('never gives a negative or invalid brightness', () => {
        const casos: [number, number][] = [
            [-0.2, 1],
            [0, 0],
            [1, 0],
            [Number.NaN, 1],
        ];
        for (const [vida, maxima] of casos) {
            for (const tipo of ['chispa', 'estela'] as const) {
                const brillo = brilloDeChispa(vida, maxima, tipo, 0.5);
                expect(Number.isFinite(brillo) && brillo >= 0).toBe(true);
            }
        }
    });
});
