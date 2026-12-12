import { describe, expect, it } from 'vitest';
import { debeAliviar } from './rendimiento';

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
