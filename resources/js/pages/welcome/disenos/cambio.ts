export type FasePantalla = 'inicio' | 'sorteando' | 'ganador';
export type MomentoDeCambio =
    | 'consulta'
    | 'antes-de-sortear'
    | 'al-cerrar-ganador';

/**
 * Un cambio de diseño hecho en el panel se aplica en el primer descanso de la pantalla:
 * enseguida si está en el inicio, o al cerrar el ganador o antes del sorteo siguiente.
 * Nunca durante una cuenta, una espera o una revelación.
 */
export function puedeCambiarDiseno(
    fase: FasePantalla,
    momento: MomentoDeCambio,
): boolean {
    return momento === 'consulta' ? fase === 'inicio' : true;
}

/**
 * Un cambio en el largo de los cartones rearma la escena solo en reposo. Con un sorteo en curso o
 * un ganador en pantalla se aplica en el montaje siguiente: al cerrar el ganador o antes de la
 * cuenta siguiente. Así el número ganador nunca desaparece de la pantalla.
 */
export function puedeRearmarPorCifras({
    enSorteo,
    revelada,
}: {
    enSorteo: boolean;
    revelada: boolean;
}): boolean {
    return !enSorteo && !revelada;
}
