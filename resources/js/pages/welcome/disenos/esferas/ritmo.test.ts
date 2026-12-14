import { describe, expect, it } from 'vitest';
import {
    duracionDeLaSalida,
    duracionDelFrenado,
    ritmoDeFrenado,
} from './ritmo';

const LIMITE_MS = 4000;

describe('ritmoDeFrenado', () => {
    it('keeps the mockup rhythm for short numbers', () => {
        expect(ritmoDeFrenado(5, 1, 0)).toEqual({
            inicio: 250,
            entreEsferas: 520,
            pausaPorGrupo: 0,
            frenado: 1050,
        });
    });

    it('stops eighteen digits faster, with a pause between groups', () => {
        const ritmo = ritmoDeFrenado(18, 6, 0);

        expect(ritmo).toEqual({
            inicio: 250,
            entreEsferas: 130,
            pausaPorGrupo: 90,
            frenado: 700,
        });
        expect(duracionDelFrenado(ritmo, 18, 6)).toBe(3610);
    });

    it('leaves the number in view within four seconds in every case', () => {
        const casos: [
            cifras: number,
            grupos: number,
            sobrantes: number,
            multi: boolean,
        ][] = [
            [1, 1, 0, false],
            [5, 1, 0, false],
            [7, 1, 0, false],
            [5, 1, 2, false],
            [3, 1, 4, false],
            [18, 6, 0, true],
            [17, 6, 1, true],
            [15, 5, 3, true],
            [8, 3, 10, true],
        ];

        for (const [cifras, grupos, sobrantes, multi] of casos) {
            const salida = duracionDeLaSalida(sobrantes, multi);
            const ritmo = ritmoDeFrenado(cifras, grupos, salida);

            expect(
                salida + duracionDelFrenado(ritmo, cifras, grupos),
            ).toBeLessThanOrEqual(LIMITE_MS);
        }
    });
});
