import type { Animador } from '../animador';

/** Colores de las lamparitas del árbol, y los de las cifras (cálida) y del marco (dorada). */
export const COLORES_DE_LUCES = [
    '#ff4040',
    '#ffc93c',
    '#3ee07f',
    '#4aa8ff',
    '#ffd9a0',
];
export const CALIDA = '#fff1c9';
export const DORADA = '#ffcc4d';

/** Recuadro con el número entero, para los que tienen caracteres que no son cifras. */
export function mostrarComoTexto(
    raiz: HTMLElement,
    carton: string,
    animador: Animador,
): void {
    const posicion = document.createElement('div');
    posicion.className = 'c-texto-pos';
    const recuadro = document.createElement('div');
    recuadro.className = 'c-texto';
    recuadro.textContent = carton;
    posicion.append(recuadro);
    raiz.append(posicion);
    animador.animar(recuadro, {
        opacity: { from: 0, to: 1 },
        scale: { from: 0.6, to: 1 },
        duration: 900,
        delay: 300,
        ease: 'outBack(1.4)',
    });
}
