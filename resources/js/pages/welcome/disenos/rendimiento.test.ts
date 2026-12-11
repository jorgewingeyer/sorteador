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
});
