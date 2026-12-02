/** Pasos de la cuenta regresiva: 3 → 2 → 1 → 0 (¡YA!). */
export const COUNTDOWN_STEPS = [
    { value: 3, ms: 1000 },
    { value: 2, ms: 1000 },
    { value: 1, ms: 1000 },
    { value: 0, ms: 700 },
];

/** Duración total: quien inicia el sorteo lo realiza recién al terminar la cuenta. */
export const COUNTDOWN_MS = COUNTDOWN_STEPS.reduce((total, step) => total + step.ms, 0);

export const sleep = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));
