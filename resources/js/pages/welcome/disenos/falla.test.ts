import { describe, expect, it, vi } from 'vitest';
import type { Escena } from './escena';
import { avisoDeFalla, cuadroSeguro } from './falla';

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

describe('cuadroSeguro', () => {
    it('keeps drawing while the frames succeed', () => {
        const dibujar = vi.fn();
        const alFallar = vi.fn();
        const cuadro = cuadroSeguro(dibujar, alFallar);

        expect(cuadro()).toBe(true);
        expect(cuadro()).toBe(true);
        expect(dibujar).toHaveBeenCalledTimes(2);
        expect(alFallar).not.toHaveBeenCalled();
    });

    it('stops drawing and hands the screen over when a frame throws', () => {
        const error = new Error('cuadro');
        const dibujar = vi.fn(() => {
            throw error;
        });
        const alFallar = vi.fn();
        const cuadro = cuadroSeguro(dibujar, alFallar);

        expect(cuadro()).toBe(false);
        expect(cuadro()).toBe(false);
        expect(dibujar).toHaveBeenCalledOnce();
        expect(alFallar).toHaveBeenCalledExactlyOnceWith(error);
    });
});
