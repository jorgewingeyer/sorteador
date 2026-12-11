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
