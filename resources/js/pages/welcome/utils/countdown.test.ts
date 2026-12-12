import { afterEach, describe, expect, it, vi } from 'vitest';
import { correrCuenta } from './countdown';

describe('correrCuenta', () => {
    afterEach(() => vi.useRealTimers());

    it('announces 3, 2, 1 and ¡YA! with the times of today and ends at 3.7 seconds', async () => {
        vi.useFakeTimers();
        const pasos: [number, number][] = [];
        const inicio = Date.now();

        const cuenta = correrCuenta((valor) =>
            pasos.push([valor, Date.now() - inicio]),
        );
        await vi.advanceTimersByTimeAsync(3700);
        await cuenta;

        expect(pasos).toEqual([
            [3, 0],
            [2, 1000],
            [1, 2000],
            [0, 3000],
        ]);
        expect(Date.now() - inicio).toBe(3700);
    });
});
