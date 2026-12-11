const MUESTRAS_MINIMAS = 60;
const CUADROS_POR_SEGUNDO_MINIMOS = 30;

/** Con menos de 30 cuadros por segundo en reposo, la escena 3D baja su carga. */
export function debeAliviar(tiemposMs: number[]): boolean {
    if (tiemposMs.length < MUESTRAS_MINIMAS) return false;

    const promedio =
        tiemposMs.reduce((total, tiempo) => total + tiempo, 0) /
        tiemposMs.length;

    return promedio > 1000 / CUADROS_POR_SEGUNDO_MINIMOS;
}

export function soportaWebGL2(): boolean {
    try {
        return Boolean(document.createElement('canvas').getContext('webgl2'));
    } catch {
        return false;
    }
}

let webgl2Detectado: boolean | null = null;

/** Igual que `soportaWebGL2`, pero se mide una sola vez por página. */
export function webgl2Disponible(): boolean {
    return (webgl2Detectado ??= soportaWebGL2());
}
