import type { FabricaDeEscena } from './escena';

/** Diseños de la pantalla. Deben coincidir con `App\Enums\DisenoPantalla`. */
export const DISENOS = [
    'clasico',
    'urna',
    'bolillero',
    'maquina-de-aire',
    'navidad-regalo',
    'navidad-esferas',
    'navidad-luces',
    'anio-nuevo',
] as const;

export type DisenoId = (typeof DISENOS)[number];
export type DisenoFestivo = Exclude<DisenoId, 'clasico'>;

/** Módulo que dibuja un diseño. Los de Navidad tienen una alternativa 2D para equipos sin WebGL 2. */
export type ModuloDeEscena =
    | 'regalo'
    | 'esferas'
    | 'luces-3d'
    | 'luces-2d'
    | 'anio'
    | 'urna'
    | 'bolillero'
    | 'maquina';
export type Tema =
    | 'regalo'
    | 'esferas'
    | 'luces'
    | 'anio'
    | 'urna'
    | 'bolillero'
    | 'maquina';

/** Un valor que el navegador no conoce se muestra como Clásico. */
export function normalizarDiseno(valor: unknown): DisenoId {
    return DISENOS.find((diseno) => diseno === valor) ?? 'clasico';
}

/** `null`: el diseño no tiene versión sin WebGL 2 y la pantalla muestra el Clásico. */
export function moduloDeEscena(
    diseno: DisenoFestivo,
    webgl2: boolean,
): ModuloDeEscena | null {
    switch (diseno) {
        case 'navidad-regalo':
            return webgl2 ? 'regalo' : 'esferas';
        case 'navidad-esferas':
            return 'esferas';
        case 'navidad-luces':
            return webgl2 ? 'luces-3d' : 'luces-2d';
        case 'anio-nuevo':
            return webgl2 ? 'anio' : null;
        case 'urna':
            return webgl2 ? 'urna' : null;
        case 'bolillero':
            return webgl2 ? 'bolillero' : null;
        case 'maquina-de-aire':
            return webgl2 ? 'maquina' : null;
    }
}

export function temaDe(modulo: ModuloDeEscena): Tema {
    return modulo === 'luces-3d' || modulo === 'luces-2d' ? 'luces' : modulo;
}

const ESCENAS_3D: readonly ModuloDeEscena[] = [
    'regalo',
    'luces-3d',
    'anio',
    'urna',
    'bolillero',
    'maquina',
];

export function esEscena3D(modulo: ModuloDeEscena): boolean {
    return ESCENAS_3D.includes(modulo);
}

/**
 * Cada escena se descarga recién cuando se usa: la pantalla no carga three.js si el diseño no lo necesita.
 */
const CARGADORES: Record<
    ModuloDeEscena,
    () => Promise<{ default: FabricaDeEscena }>
> = {
    esferas: () => import('./esferas/esferas'),
    regalo: () => import('./regalo/regalo'),
    'luces-3d': () => import('./luces/luces-3d'),
    'luces-2d': () => import('./luces/luces-2d'),
    anio: () => import('./anio-nuevo/anio-nuevo'),
    urna: () => import('./urna/urna'),
    bolillero: () => import('./bolillero/bolillero'),
    maquina: () => import('./maquina-de-aire/maquina'),
};

/** Si la descarga falla, `null`: la pantalla muestra el Clásico. */
export async function cargarEscena(
    modulo: ModuloDeEscena,
): Promise<FabricaDeEscena | null> {
    try {
        return (await CARGADORES[modulo]()).default;
    } catch (error) {
        console.error(error);
        return null;
    }
}
