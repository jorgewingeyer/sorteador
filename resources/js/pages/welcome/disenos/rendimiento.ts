const MUESTRAS_MINIMAS = 60;
const CUADROS_POR_SEGUNDO_MINIMOS = 30;

/**
 * Con menos de 30 cuadros por segundo en reposo, la escena 3D baja su carga. Se usa la mediana y
 * no el promedio: los tirones de la carga (el navegador compila los shaders) son pocos y largos,
 * y no indican un equipo lento; un equipo lento hace lentos casi todos los cuadros.
 */
export function debeAliviar(tiemposMs: number[]): boolean {
    if (tiemposMs.length < MUESTRAS_MINIMAS) return false;

    const ordenados = [...tiemposMs].sort((a, b) => a - b);
    const medio = Math.floor(ordenados.length / 2);
    const mediana =
        ordenados.length % 2
            ? ordenados[medio]
            : (ordenados[medio - 1] + ordenados[medio]) / 2;

    return mediana > 1000 / CUADROS_POR_SEGUNDO_MINIMOS;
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
