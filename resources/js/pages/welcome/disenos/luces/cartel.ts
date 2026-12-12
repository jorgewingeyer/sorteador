import {
    agruparCifras,
    esAnimablePorCifra,
    repartirEnRenglones,
} from '../numeros';

/** Cifras de 5×7 lamparitas: cada fila es un renglón de 5 celdas, 1 = encendida. */
export const FUENTE: Record<string, readonly string[]> = {
    0: ['01110', '10001', '10001', '10001', '10001', '10001', '01110'],
    1: ['00100', '01100', '00100', '00100', '00100', '00100', '01110'],
    2: ['01110', '10001', '00001', '00010', '00100', '01000', '11111'],
    3: ['11111', '00010', '00100', '00010', '00001', '10001', '01110'],
    4: ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
    5: ['11111', '10000', '11110', '00001', '00001', '10001', '01110'],
    6: ['00110', '01000', '10000', '11110', '10001', '10001', '01110'],
    7: ['11111', '00001', '00010', '00100', '01000', '01000', '01000'],
    8: ['01110', '10001', '10001', '01110', '10001', '10001', '01110'],
    9: ['01110', '10001', '10001', '01111', '00001', '00010', '01100'],
};

/** Separación entre cifras, entre grupos y entre renglones, y margen del marco, en celdas. */
const GAP = 1.4;
const GROUP_GAP = 3.2;
const PITCH = 9.4;
const PAD = 1.7;
/** Alto de una cifra, en celdas (7 filas: de 0 a 6). */
const ALTO_DE_CIFRA = 6;
/** Trazos que puede necesitar una cifra como máximo (el 8 usa 18): la escena 3D los prepara al montarse. */
export const MAXIMO_DE_TRAZOS_POR_CIFRA = 20;
/** Centro vertical del cartel, en alto de pantalla. */
const CENTRO = 0.49;

export interface PuntoDelCartel {
    x: number;
    y: number;
    /** Índice de la cifra dentro del número. */
    k: number;
    /** Fila y columna dentro de la cifra. */
    r: number;
    c: number;
}

export interface Cartel {
    puntos: PuntoDelCartel[];
    /** Distancia entre lamparitas vecinas. */
    paso: number;
    marco: { x0: number; y0: number; x1: number; y1: number };
}

/** Parte de la pantalla que puede ocupar el cartel: ancho y alto, de 0 a 1. */
export interface Margen {
    ancho: number;
    alto: number;
}

const columnasDelRenglon = (renglon: string[]) => {
    const cifras = renglon.join('').length;

    return (
        cifras * 5 +
        (cifras - renglon.length) * GAP +
        (renglon.length - 1) * GROUP_GAP
    );
};

/**
 * Dónde va cada lamparita para escribir el número como un cartel luminoso, en unidades de
 * alto de pantalla, con `x = 0` en el centro e `y` desde arriba. Un número largo va en grupos
 * de 3 y renglones de hasta 9 cifras. Solo dibuja cifras del 0 al 9: con otro carácter falla,
 * para no reemplazarlo nunca por otro.
 */
export function armarCartel(
    carton: string,
    proporcion: number,
    maximo: number,
    margen: Margen = { ancho: 0.8, alto: 0.5 },
): Cartel {
    if (!esAnimablePorCifra(carton))
        throw new Error('El cartel de luces solo dibuja de 1 a 18 cifras.');

    const renglones = repartirEnRenglones(agruparCifras(carton));
    const filas = renglones.length;
    const columnas = Math.max(...renglones.map(columnasDelRenglon));
    const alto = (filas - 1) * PITCH + ALTO_DE_CIFRA;
    const paso = Math.min(
        maximo,
        (proporcion * margen.ancho) / columnas,
        margen.alto / (alto + 2 * PAD),
    );
    const arriba = CENTRO - (alto * paso) / 2;

    const puntos: PuntoDelCartel[] = [];
    let k = 0;
    renglones.forEach((renglon, fila) => {
        let dx = -((columnasDelRenglon(renglon) - 1) * paso) / 2;
        const y0 = arriba + fila * PITCH * paso;
        renglon.forEach((grupo, indice) => {
            if (indice > 0) dx += (GROUP_GAP - GAP) * paso;
            for (const cifra of grupo) {
                const x0 = dx;
                FUENTE[cifra].forEach((bits, r) =>
                    [...bits].forEach((bit, c) => {
                        if (bit === '1')
                            puntos.push({
                                x: x0 + c * paso,
                                y: y0 + r * paso,
                                k,
                                r,
                                c,
                            });
                    }),
                );
                dx += (5 + GAP) * paso;
                k++;
            }
        });
    });

    const x1 = ((columnas - 1) * paso) / 2 + PAD * paso;

    return {
        puntos,
        paso,
        marco: {
            x0: -x1,
            y0: arriba - PAD * paso,
            x1,
            y1: arriba + alto * paso + PAD * paso,
        },
    };
}

/** Punto a la distancia `d` sobre el borde de un rectángulo, en sentido horario desde arriba a la izquierda. */
export function puntoSobreElMarco(
    x0: number,
    y0: number,
    x1: number,
    y1: number,
    d: number,
): { x: number; y: number } {
    const w = x1 - x0;
    const h = y1 - y0;
    if (d < w) return { x: x0 + d, y: y0 };
    d -= w;
    if (d < h) return { x: x1, y: y0 + d };
    d -= h;
    if (d < w) return { x: x1 - d, y: y1 };
    d -= w;

    return { x: x0, y: y1 - d };
}

/**
 * Pares de lamparitas vecinas de una misma cifra, como índices de `puntos`: al unirlas con un
 * trazo, el número se lee como un cartel luminoso. Las diagonales se unen solo si no hay un
 * vecino en línea recta que ya cierre la esquina.
 */
export function trazosDelCartel(puntos: PuntoDelCartel[]): [number, number][] {
    const celdas = new Map<string, number>();
    puntos.forEach((p, i) => celdas.set(`${p.k}:${p.r}:${p.c}`, i));
    const hay = (k: number, r: number, c: number) =>
        celdas.has(`${k}:${r}:${c}`);

    const trazos: [number, number][] = [];
    puntos.forEach((p, i) => {
        const unir = (r: number, c: number) => {
            const otro = celdas.get(`${p.k}:${r}:${c}`);
            if (otro !== undefined) trazos.push([i, otro]);
        };
        unir(p.r, p.c + 1);
        unir(p.r + 1, p.c);
        if (!hay(p.k, p.r, p.c + 1) && !hay(p.k, p.r + 1, p.c))
            unir(p.r + 1, p.c + 1);
        if (!hay(p.k, p.r, p.c - 1) && !hay(p.k, p.r + 1, p.c))
            unir(p.r + 1, p.c - 1);
    });

    return trazos;
}
