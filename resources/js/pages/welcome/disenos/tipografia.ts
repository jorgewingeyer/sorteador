/**
 * Espera la tipografía del número, como máximo `limiteMs`. Si no carga a tiempo o falla (por
 * ejemplo, sin acceso a Google Fonts), sigue igual: el número se dibuja con la de reserva y la
 * revelación no se demora. Nunca rechaza.
 */
export async function esperarTipografia(
    cargar: () => Promise<unknown>,
    esperar: (ms: number) => Promise<void>,
    limiteMs = 500,
): Promise<void> {
    await Promise.race([
        cargar().then(
            () => undefined,
            () => undefined,
        ),
        esperar(limiteMs),
    ]);
}
