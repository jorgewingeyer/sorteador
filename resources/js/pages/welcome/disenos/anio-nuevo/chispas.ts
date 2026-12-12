/**
 * Brillo de una chispa de los fuegos artificiales según la vida que le queda. Nunca es negativo
 * ni inválido: un valor inválido (`NaN`) se esparce con el resplandor y deja la pantalla en blanco.
 */
export function brilloDeChispa(
    vida: number,
    vidaMaxima: number,
    tipo: 'chispa' | 'estela',
    azar: number,
): number {
    const cociente = vida / vidaMaxima;
    const apagado = Number.isFinite(cociente)
        ? Math.min(1, Math.max(0, cociente))
        : 0;

    return tipo === 'estela'
        ? apagado * 1.1
        : 2.3 * Math.pow(apagado, 1.3) * (0.7 + 0.3 * azar);
}
