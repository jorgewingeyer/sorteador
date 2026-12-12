/**
 * Falla si la promesa no termina en `ms`. Una escena trabada no deja a la pantalla esperando:
 * la falla la pasa al Clásico, que muestra el número.
 */
export function conLimite<T>(
    promesa: Promise<T>,
    ms: number,
    motivo: string,
): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        const temporizador = setTimeout(() => reject(new Error(motivo)), ms);
        promesa.then(
            (valor) => {
                clearTimeout(temporizador);
                resolve(valor);
            },
            (error: unknown) => {
                clearTimeout(temporizador);
                reject(error);
            },
        );
    });
}
