import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { conLimite } from './limite';

describe('conLimite', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('returns the result of a reveal that ends in time', async () => {
        const revelacion = new Promise<string>((resolve) =>
            setTimeout(() => resolve('listo'), 3000),
        );
        const conTope = conLimite(revelacion, 6000, 'tarde');

        await vi.advanceTimersByTimeAsync(3000);

        await expect(conTope).resolves.toBe('listo');
    });

    it('fails a reveal that never ends, so the screen falls back to the classic design', async () => {
        const trabada = new Promise<void>(() => {});
        const conTope = conLimite(trabada, 6000, 'tarde');
        const resultado = expect(conTope).rejects.toThrow('tarde');

        await vi.advanceTimersByTimeAsync(6000);

        await resultado;
    });

    it('passes the error of a failing reveal through', async () => {
        const fallida = Promise.reject(new Error('falla de la escena'));

        await expect(conLimite(fallida, 6000, 'tarde')).rejects.toThrow(
            'falla de la escena',
        );
    });
});
