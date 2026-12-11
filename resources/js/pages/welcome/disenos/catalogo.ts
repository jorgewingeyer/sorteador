import type { FabricaDeEscena } from './escena';

/** Diseños de la pantalla. Deben coincidir con `App\Enums\DisenoPantalla`. */
export const DISENOS = [
    'clasico',
    'navidad-regalo',
    'navidad-esferas',
    'navidad-luces',
] as const;

export type DisenoId = (typeof DISENOS)[number];
export type DisenoFestivo = Exclude<DisenoId, 'clasico'>;

/** Módulo que dibuja un diseño. Un diseño 3D tiene una alternativa 2D para equipos sin WebGL 2. */
export type ModuloDeEscena = 'regalo' | 'esferas' | 'luces-3d' | 'luces-2d';
export type Tema = 'regalo' | 'esferas' | 'luces';

/** Un valor que el navegador no conoce se muestra como Clásico. */
export function normalizarDiseno(valor: unknown): DisenoId {
    return DISENOS.find((diseno) => diseno === valor) ?? 'clasico';
}

export function moduloDeEscena(
    diseno: DisenoFestivo,
    webgl2: boolean,
): ModuloDeEscena {
    switch (diseno) {
        case 'navidad-regalo':
            return webgl2 ? 'regalo' : 'esferas';
        case 'navidad-esferas':
            return 'esferas';
        case 'navidad-luces':
            return webgl2 ? 'luces-3d' : 'luces-2d';
    }
}

export function temaDe(modulo: ModuloDeEscena): Tema {
    return modulo === 'luces-3d' || modulo === 'luces-2d' ? 'luces' : modulo;
}

export function esEscena3D(modulo: ModuloDeEscena): boolean {
    return modulo === 'regalo' || modulo === 'luces-3d';
}

/**
 * Cada escena se descarga recién cuando se usa: la pantalla no carga three.js si el diseño no lo necesita.
 * Las escenas se agregan acá a medida que existen.
 */
const CARGADORES: Partial<
    Record<ModuloDeEscena, () => Promise<{ default: FabricaDeEscena }>>
> = {
    esferas: () => import('./esferas/esferas'),
    regalo: () => import('./regalo/regalo'),
};

export function tieneEscena(modulo: ModuloDeEscena): boolean {
    return CARGADORES[modulo] !== undefined;
}

/** Sin cargador, o si la descarga falla, `null`: la pantalla muestra el Clásico. */
export async function cargarEscena(
    modulo: ModuloDeEscena,
): Promise<FabricaDeEscena | null> {
    const cargador = CARGADORES[modulo];
    if (!cargador) return null;

    try {
        return (await cargador()).default;
    } catch (error) {
        console.error(error);
        return null;
    }
}
