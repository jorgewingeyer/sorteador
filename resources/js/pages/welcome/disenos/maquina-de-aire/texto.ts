import { renglonesDelNumero } from '../numeros';

/**
 * Texto de la cápsula ganadora, en una sola línea: 18 cifras van en 6 grupos de 3. Un número más
 * largo sigue en la misma línea (la cápsula se achica para que entre): nunca se pierde un carácter.
 */
export function textoDeLaCapsula(carton: string): string {
    return renglonesDelNumero(carton, 6).join(' ');
}
