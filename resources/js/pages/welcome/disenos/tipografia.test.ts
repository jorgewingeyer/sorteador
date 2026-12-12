import { describe, expect, it, vi } from 'vitest';
import { esperarTipografia } from './tipografia';

const nunca = () => new Promise<never>(() => {});

describe('esperarTipografia', () => {
    it('waits for the font when it loads in time', async () => {
        let cargada = false;

        await esperarTipografia(async () => {
            cargada = true;
        }, nunca);

        expect(cargada).toBe(true);
    });

    it('does not wait past the limit when the font never loads', async () => {
        const esperar = vi.fn(() => Promise.resolve());

        await esperarTipografia(nunca, esperar, 500);

        expect(esperar).toHaveBeenCalledWith(500);
    });

    it('ignores a font that fails to load', async () => {
        await expect(
            esperarTipografia(
                () => Promise.reject(new Error('sin red')),
                nunca,
            ),
        ).resolves.toBeUndefined();
    });
});
