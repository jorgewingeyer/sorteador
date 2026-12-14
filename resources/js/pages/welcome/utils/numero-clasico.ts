import { agruparCifras } from '../disenos/numeros';

const TAMANO_DE_HOY = 'clamp(4rem, 22vmin, 22rem)';
const MAXIMO_SIN_ACHICAR = 7;
/** Ancho aproximado de una cifra de Montserrat 900, en proporción a su alto. */
const ANCHO_DE_CIFRA = 0.68;

/** Número del Clásico: en grupos de 3 si es largo, achicado hasta entrar en el 90 % del ancho. */
export function numeroClasico(carton: string): {
    texto: string;
    fontSize: string;
} {
    const texto = agruparCifras(carton).join(' ');

    if (texto.length <= MAXIMO_SIN_ACHICAR)
        return { texto, fontSize: TAMANO_DE_HOY };

    return {
        texto,
        fontSize: `min(22vmin, ${(90 / (texto.length * ANCHO_DE_CIFRA)).toFixed(2)}vw)`,
    };
}
