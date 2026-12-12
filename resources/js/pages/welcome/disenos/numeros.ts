const SOLO_CIFRAS = /^\d+$/;
const ANIMABLE_POR_CIFRA = /^\d{1,18}$/;
const MAXIMO_ENTERO = 7;
const TAMANO_DE_GRUPO = 3;
const GRUPOS_POR_RENGLON = 3;

/**
 * Parte un número largo en grupos de 3 cifras desde la izquierda (18 cifras: 6 grupos).
 * Hasta 7 cifras, o si no son solo cifras, queda entero. Los grupos son solo visuales.
 */
export function agruparCifras(carton: string): string[] {
    if (carton.length <= MAXIMO_ENTERO || !SOLO_CIFRAS.test(carton))
        return [carton];

    const grupos: string[] = [];
    for (let i = 0; i < carton.length; i += TAMANO_DE_GRUPO)
        grupos.push(carton.slice(i, i + TAMANO_DE_GRUPO));

    return grupos;
}

/** Reparte los grupos en renglones parejos de hasta 3 grupos (18 cifras: 2 renglones de 9). */
export function repartirEnRenglones(grupos: string[]): string[][] {
    if (grupos.length <= GRUPOS_POR_RENGLON) return [grupos];

    const renglones = Math.ceil(grupos.length / GRUPOS_POR_RENGLON);
    const porRenglon = Math.ceil(grupos.length / renglones);
    const resultado: string[][] = [];
    for (let i = 0; i < grupos.length; i += porRenglon)
        resultado.push(grupos.slice(i, i + porRenglon));

    return resultado;
}

/** Las animaciones cifra por cifra solo dibujan del 0 al 9 y hasta 18 cifras. */
export function esAnimablePorCifra(carton: string): boolean {
    return ANIMABLE_POR_CIFRA.test(carton);
}

/**
 * Renglones con que una escena 3D escribe el número: hasta 7 cifras entero, más largo en grupos
 * de 3 con hasta `gruposPorRenglon` grupos por renglón, repartidos parejo. Con letras o símbolos,
 * entero en una línea.
 */
export function renglonesDelNumero(
    carton: string,
    gruposPorRenglon: 3 | 6,
): string[] {
    const grupos = agruparCifras(carton);
    if (grupos.length <= gruposPorRenglon) return [grupos.join(' ')];

    const renglones = Math.ceil(grupos.length / gruposPorRenglon);
    const porRenglon = Math.ceil(grupos.length / renglones);
    const resultado: string[] = [];
    for (let i = 0; i < grupos.length; i += porRenglon)
        resultado.push(grupos.slice(i, i + porRenglon).join(' '));

    return resultado;
}
