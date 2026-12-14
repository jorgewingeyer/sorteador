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

/** En modo liviano, el lienzo se dibuja como máximo a este tamaño en su lado más largo. */
export const LADO_MAXIMO_LIVIANO = 1920;

/**
 * Píxeles de dibujo por punto de pantalla. En modo normal sigue la pantalla, hasta el doble de
 * densidad. En modo liviano, uno por punto como máximo y el lado mayor hasta 1920: una pantalla
 * LED 4K conectada a un equipo modesto no obliga a dibujar en 4K.
 */
export function densidadDeDibujo(
    ancho: number,
    alto: number,
    densidadPantalla: number,
    liviano: boolean,
): number {
    if (!liviano) return Math.min(densidadPantalla, 2);

    const ladoMayor = Math.max(ancho, alto);
    if (ladoMayor <= 0) return 1;

    return Math.min(1, LADO_MAXIMO_LIVIANO / ladoMayor);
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
