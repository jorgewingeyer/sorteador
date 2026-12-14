/** Lo que dura la revelación como mínimo: las lamparitas vuelan y se encienden los trazos. */
export const REVELACION_MS = 2400;
/** Vuelo de cada lamparita hasta su lugar en el cartel. */
export const VUELO_MS = 1300;
/** Retraso al azar de cada lamparita, para que no lleguen todas juntas. */
export const DESORDEN_MS = 320;
/** Cuándo se encienden los trazos entre lamparitas. */
export const TRAZOS_MS = 1900;

/** Espera entre una cifra y la siguiente: el número aparece de izquierda a derecha. */
export const pasoEntreCifras = (cifras: number): number =>
    Math.min(140, 900 / cifras);

/** Termina cuando llegó la última lamparita, y nunca antes de `REVELACION_MS`. */
export const duracionDeLaRevelacion = (cifras: number): number =>
    Math.max(
        REVELACION_MS,
        (cifras - 1) * pasoEntreCifras(cifras) + DESORDEN_MS + VUELO_MS,
    );
