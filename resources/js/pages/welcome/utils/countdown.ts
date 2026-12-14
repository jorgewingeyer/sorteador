/** Pasos de la cuenta regresiva: 3 → 2 → 1 → 0 (¡YA!). */
export const COUNTDOWN_STEPS = [
    { value: 3, ms: 1000 },
    { value: 2, ms: 1000 },
    { value: 1, ms: 1000 },
    { value: 0, ms: 700 },
];

/** Duración total: quien inicia el sorteo lo realiza recién al terminar la cuenta. */
export const COUNTDOWN_MS = COUNTDOWN_STEPS.reduce(
    (total, step) => total + step.ms,
    0,
);

export const sleep = (ms: number) =>
    new Promise<void>((resolve) => setTimeout(resolve, ms));

/** Recorre la cuenta regresiva y avisa cada paso. Termina a los 3,7 s, cuando se pide el resultado. */
export async function correrCuenta(
    alPaso: (valor: number) => void,
): Promise<void> {
    for (const step of COUNTDOWN_STEPS) {
        alPaso(step.value);
        await sleep(step.ms);
    }
}
