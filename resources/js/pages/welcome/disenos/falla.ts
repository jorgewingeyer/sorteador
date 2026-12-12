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

/**
 * Cuadro de una escena que no se congela en silencio: si el dibujo falla, avisa una sola vez y
 * deja de dibujar, para que la pantalla pase al Clásico con el número a la vista.
 */
export function cuadroSeguro(
    dibujar: () => void,
    alFallar: (error: unknown) => void,
): () => boolean {
    let fallido = false;

    return () => {
        if (fallido) return false;

        try {
            dibujar();

            return true;
        } catch (error) {
            fallido = true;
            alFallar(error);

            return false;
        }
    };
}
