import { describe, expect, it, vi } from 'vitest';
import type { Escena } from './escena';
import { avisoDeFalla } from './falla';

describe('avisoDeFalla', () => {
    it('hands the screen over when the mounted scene fails', () => {
        const escena = {} as Escena;
        const fallar = vi.fn();

        avisoDeFalla(escena, () => escena, fallar)(new Error('contexto'));

        expect(fallar).toHaveBeenCalledOnce();
    });

    it('ignores a failure from a scene that is no longer mounted', () => {
        const fallar = vi.fn();

        avisoDeFalla({} as Escena, () => null, fallar)(new Error('contexto'));
        avisoDeFalla(
            {} as Escena,
            () => ({}) as Escena,
            fallar,
        )(new Error('contexto'));

        expect(fallar).not.toHaveBeenCalled();
    });

    it('reports a failure only once', () => {
        const escena = {} as Escena;
        const fallar = vi.fn();
        const avisar = avisoDeFalla(escena, () => escena, fallar);

        avisar(new Error('uno'));
        avisar(new Error('dos'));

        expect(fallar).toHaveBeenCalledOnce();
    });
});
