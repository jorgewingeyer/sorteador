import { describe, expect, it } from 'vitest';
import {
    cargarEscena,
    esEscena3D,
    moduloDeEscena,
    normalizarDiseno,
    temaDe,
} from './catalogo';

describe('normalizarDiseno', () => {
    it('keeps a known design and shows the classic one for anything else', () => {
        expect(normalizarDiseno('navidad-luces')).toBe('navidad-luces');
        expect(normalizarDiseno('carnaval')).toBe('clasico');
        expect(normalizarDiseno(null)).toBe('clasico');
    });
});

describe('moduloDeEscena', () => {
    it('uses the 3D scenes when the computer supports WebGL 2', () => {
        expect(moduloDeEscena('navidad-regalo', true)).toBe('regalo');
        expect(moduloDeEscena('navidad-luces', true)).toBe('luces-3d');
    });

    it('falls back to 2D scenes without WebGL 2', () => {
        expect(moduloDeEscena('navidad-regalo', false)).toBe('esferas');
        expect(moduloDeEscena('navidad-esferas', false)).toBe('esferas');
        expect(moduloDeEscena('navidad-luces', false)).toBe('luces-2d');
    });

    it('knows the theme and whether a scene is 3D', () => {
        expect(temaDe('luces-2d')).toBe('luces');
        expect(esEscena3D('regalo')).toBe(true);
        expect(esEscena3D('luces-2d')).toBe(false);
    });
});

describe('cargarEscena', () => {
    it('returns null for a scene that has no loader yet', async () => {
        expect(await cargarEscena('luces-3d')).toBeNull();
    });
});
