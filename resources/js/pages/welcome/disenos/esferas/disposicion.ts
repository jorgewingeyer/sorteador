import { agruparCifras, repartirEnRenglones } from '../numeros';

/** Cifras por guirnalda con que se muestra un cartón de `n` cifras. */
export function cifrasPorGuirnalda(n: number): number[] {
    return repartirEnRenglones(agruparCifras('0'.repeat(n))).map(
        (grupos) => grupos.join('').length,
    );
}

/**
 * Si el cartón no entra en las guirnaldas preparadas, se rearman con su largo real. Alcanza con
 * que se vayan volando las esferas que sobran cuando el resto queda en los mismos renglones que
 * tendría el cartón; si no, los renglones quedarían disparejos.
 */
export function hayQueRearmar(preparadas: number, n: number): boolean {
    if (n > preparadas) return true;

    const destino = cifrasPorGuirnalda(n);
    const quedan: number[] = [];
    let resto = n;
    for (const cantidad of cifrasPorGuirnalda(preparadas)) {
        if (resto === 0) break;
        const enEsta = Math.min(cantidad, resto);
        quedan.push(enEsta);
        resto -= enEsta;
    }

    return (
        quedan.length !== destino.length ||
        quedan.some((cantidad, i) => cantidad !== destino[i])
    );
}
