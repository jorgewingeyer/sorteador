import { describe, expect, it } from 'vitest';
import { lockWindowMs, MAX_DRAW_MS } from './useDrawTurn';

describe('lockWindowMs', () => {
    it('locks until the end of the countdown once the winner is known', () => {
        expect(
            lockWindowMs({ segundos: 5, ganador: { numero: '0001' } as never }),
        ).toBe(5000);
    });

    it('keeps the lock long enough for the draw while the winner is not known', () => {
        expect(lockWindowMs({ segundos: 10, ganador: null })).toBe(MAX_DRAW_MS);
        expect(lockWindowMs({ segundos: 120, ganador: null })).toBe(120_000);
    });
});
