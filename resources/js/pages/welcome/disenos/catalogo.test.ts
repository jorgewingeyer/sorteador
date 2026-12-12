import { describe, expect, it, vi } from 'vitest';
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

describe('3D-only designs', () => {
    it('knows the New Year design', () => {
        expect(normalizarDiseno('anio-nuevo')).toBe('anio-nuevo');
        expect(moduloDeEscena('anio-nuevo', true)).toBe('anio');
        expect(temaDe('anio')).toBe('anio');
        expect(esEscena3D('anio')).toBe(true);
    });

    it('knows the urn design', () => {
        expect(normalizarDiseno('urna')).toBe('urna');
        expect(moduloDeEscena('urna', true)).toBe('urna');
        expect(temaDe('urna')).toBe('urna');
        expect(esEscena3D('urna')).toBe(true);
    });

    it('knows the ball drum design', () => {
        expect(normalizarDiseno('bolillero')).toBe('bolillero');
        expect(moduloDeEscena('bolillero', true)).toBe('bolillero');
        expect(temaDe('bolillero')).toBe('bolillero');
        expect(esEscena3D('bolillero')).toBe(true);
    });

    it('knows the air-blown ball machine design', () => {
        expect(normalizarDiseno('maquina-de-aire')).toBe('maquina-de-aire');
        expect(moduloDeEscena('maquina-de-aire', true)).toBe('maquina');
        expect(temaDe('maquina')).toBe('maquina');
        expect(esEscena3D('maquina')).toBe(true);
    });

    it('shows the classic design for a 3D-only design without WebGL 2', () => {
        expect(moduloDeEscena('anio-nuevo', false)).toBeNull();
        expect(moduloDeEscena('urna', false)).toBeNull();
        expect(moduloDeEscena('bolillero', false)).toBeNull();
        expect(moduloDeEscena('maquina-de-aire', false)).toBeNull();
    });
});

vi.mock('./luces/luces-2d', () => {
    throw new Error('Sin conexión');
});

describe('cargarEscena', () => {
    it('returns null when the scene cannot be downloaded', async () => {
        const consola = vi.spyOn(console, 'error').mockImplementation(() => {});

        expect(await cargarEscena('luces-2d')).toBeNull();
        expect(consola).toHaveBeenCalled();
        consola.mockRestore();
    });
});
