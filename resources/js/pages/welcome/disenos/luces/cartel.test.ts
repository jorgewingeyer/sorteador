import { describe, expect, it } from 'vitest';
import {
    armarCartel,
    FUENTE,
    MAXIMO_DE_TRAZOS_POR_CIFRA,
    trazosDelCartel,
} from './cartel';

const unos = (texto: string) =>
    [...texto].reduce(
        (n, d) => n + FUENTE[d].join('').split('1').length - 1,
        0,
    );

describe('armarCartel', () => {
    it('places one light per lit cell of every digit', () => {
        const corto = armarCartel('48213', 16 / 9, 0.05);

        expect(corto.puntos).toHaveLength(unos('48213'));
        expect(new Set(corto.puntos.map((p) => p.k))).toEqual(
            new Set([0, 1, 2, 3, 4]),
        );
    });

    it('keeps leading zeros as digits of their own', () => {
        const ceros = armarCartel('00000', 16 / 9, 0.05);

        expect(ceros.puntos).toHaveLength(unos('00000'));
        expect(new Set(ceros.puntos.map((p) => p.k)).size).toBe(5);
    });

    it('writes 18 digits in two rows of 9 inside the frame and the screen', () => {
        const largo = armarCartel('482130957316028453', 16 / 9, 0.044);
        const primerRenglon = largo.puntos
            .filter((p) => p.k < 9)
            .map((p) => p.y);
        const segundoRenglon = largo.puntos
            .filter((p) => p.k >= 9)
            .map((p) => p.y);

        expect(largo.puntos).toHaveLength(unos('482130957316028453'));
        expect(Math.min(...segundoRenglon)).toBeGreaterThan(
            Math.max(...primerRenglon),
        );
        for (const p of largo.puntos) {
            expect(Math.abs(p.x)).toBeLessThan(16 / 9 / 2);
            expect(p.y).toBeGreaterThan(largo.marco.y0);
            expect(p.y).toBeLessThan(largo.marco.y1);
        }
    });

    it('fits a narrow screen by shrinking the step', () => {
        const ancho = armarCartel('482130957316028453', 16 / 9, 0.044);
        const angosto = armarCartel('482130957316028453', 4 / 3, 0.044);

        expect(angosto.paso).toBeLessThan(ancho.paso);
        for (const p of angosto.puntos)
            expect(Math.abs(p.x)).toBeLessThan(4 / 3 / 2);
    });

    it('refuses a number with characters it cannot draw', () => {
        expect(() => armarCartel('AB-4821', 16 / 9, 0.05)).toThrow();
    });

    it('links only neighbouring lights of the same digit', () => {
        const cartel = armarCartel('1047', 16 / 9, 0.05);
        const trazos = trazosDelCartel(cartel.puntos);

        expect(trazos.length).toBeGreaterThan(0);
        for (const [a, b] of trazos) {
            const p = cartel.puntos[a];
            const q = cartel.puntos[b];
            expect(p.k).toBe(q.k);
            expect(Math.max(Math.abs(p.r - q.r), Math.abs(p.c - q.c))).toBe(1);
        }
    });

    it('never needs more strokes per digit than the 3D scene prepares', () => {
        for (const cifra of '0123456789') {
            const { puntos } = armarCartel(cifra, 16 / 9, 0.05);

            expect(trazosDelCartel(puntos).length).toBeLessThanOrEqual(
                MAXIMO_DE_TRAZOS_POR_CIFRA,
            );
        }
    });
});
