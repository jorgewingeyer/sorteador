import { describe, expect, it } from 'vitest';
import { debeAliviar, densidadDeDibujo } from './rendimiento';

describe('debeAliviar', () => {
    it('waits for enough frames before deciding', () => {
        expect(debeAliviar(Array(59).fill(50))).toBe(false);
    });

    it('keeps the full scene at 60 frames per second', () => {
        expect(debeAliviar(Array(60).fill(16.7))).toBe(false);
    });

    it('lightens the scene under 30 frames per second', () => {
        expect(debeAliviar(Array(60).fill(40))).toBe(true);
    });

    it('ignores the shader-compile spikes of a fast machine while loading', () => {
        const fluido = Array(60).fill(16.7);
        const tirones = Array(15).fill(200);

        expect(debeAliviar([...tirones, ...fluido])).toBe(false);
    });

    it('lightens a slow machine even with a few fast frames', () => {
        const lento = Array(60).fill(45);
        const rapidos = Array(15).fill(16.7);

        expect(debeAliviar([...rapidos, ...lento])).toBe(true);
    });
});

describe('densidadDeDibujo', () => {
    it('follows the screen up to double density', () => {
        expect(densidadDeDibujo(1920, 1080, 1, false)).toBe(1);
        expect(densidadDeDibujo(1440, 900, 3, false)).toBe(2);
    });

    it('draws a 4K screen at 1920 pixels on its longest side when lightened', () => {
        expect(densidadDeDibujo(3840, 2160, 1, true)).toBe(0.5);
    });

    it('leaves a smaller screen at one pixel per point when lightened', () => {
        expect(densidadDeDibujo(1920, 1080, 1, true)).toBe(1);
        expect(densidadDeDibujo(1440, 900, 2, true)).toBe(1);
    });

    it('does not break with an empty area', () => {
        expect(densidadDeDibujo(0, 0, 1, true)).toBe(1);
    });
});
