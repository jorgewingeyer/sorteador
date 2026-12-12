import type { Escena } from './escena';

/**
 * Aviso de falla de una escena para la pantalla. Solo cuenta si la escena sigue montada (al
 * desmontarse, la propia escena suelta su placa de video) y se avisa una sola vez.
 */
export function avisoDeFalla(
    escena: Escena,
    montada: () => Escena | null,
    fallar: (error: unknown) => void,
): (error: unknown) => void {
    let avisada = false;

    return (error) => {
        if (avisada || montada() !== escena) return;

        avisada = true;
        fallar(error);
    };
}
