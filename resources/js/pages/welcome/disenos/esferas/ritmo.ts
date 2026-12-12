/** Desde que llega el resultado hasta que frena la última esfera. La especificación pide 4 s como máximo. */
const PRESUPUESTO_MS = 3800;
const MINIMO_ENTRE_ESFERAS_MS = 40;

export interface Ritmo {
    /** Espera antes de que frene la primera esfera. */
    inicio: number;
    entreEsferas: number;
    /** Pausa extra en cada grupo de 3, para que el público lo siga de a tres. */
    pausaPorGrupo: number;
    /** Lo que tarda cada esfera en frenar. */
    frenado: number;
}

/**
 * Ritmo con que frenan las esferas. Hasta 7 cifras, el del boceto; con más, más rápido y con
 * pausa por grupo. Si hace falta, se acorta la separación para no pasar del presupuesto.
 * `previoMs` es lo que ya se usó antes de empezar a frenar (las esferas que sobran salen volando).
 */
export function ritmoDeFrenado(
    cifras: number,
    grupos: number,
    previoMs: number,
): Ritmo {
    const base =
        cifras > 7
            ? { entreEsferas: 130, pausaPorGrupo: 90, frenado: 700 }
            : { entreEsferas: 520, pausaPorGrupo: 0, frenado: 1050 };
    const inicio = 250;

    if (cifras <= 1) return { inicio, ...base };

    const disponible =
        PRESUPUESTO_MS -
        previoMs -
        inicio -
        base.frenado -
        (grupos - 1) * base.pausaPorGrupo;
    const entreEsferas = Math.max(
        MINIMO_ENTRE_ESFERAS_MS,
        Math.min(base.entreEsferas, Math.floor(disponible / (cifras - 1))),
    );

    return {
        inicio,
        entreEsferas,
        pausaPorGrupo: base.pausaPorGrupo,
        frenado: base.frenado,
    };
}

export function duracionDelFrenado(
    ritmo: Ritmo,
    cifras: number,
    grupos: number,
): number {
    return (
        ritmo.inicio +
        (cifras - 1) * ritmo.entreEsferas +
        (grupos - 1) * ritmo.pausaPorGrupo +
        ritmo.frenado
    );
}

/** Salida de las esferas que sobran cuando el cartón tiene menos cifras: vuelo, escalonado y reacomodo. */
export const SALIDA = {
    corta: { vuelo: 400, escalon: 30, reacomodo: 250 },
    larga: { vuelo: 600, escalon: 60, reacomodo: 450 },
} as const;

export function duracionDeLaSalida(sobrantes: number, multi: boolean): number {
    if (sobrantes <= 0) return 0;

    const salida = multi ? SALIDA.corta : SALIDA.larga;

    return salida.vuelo + (sobrantes - 1) * salida.escalon + salida.reacomodo;
}
