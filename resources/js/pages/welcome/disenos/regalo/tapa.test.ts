import * as THREE from 'three';
import { describe, expect, it } from 'vitest';
import { crearTapaVoladora, MEDIDAS_TAPA } from './tapa';

const ARRIBA = new THREE.Vector3(0, 1, 0);
/** Giro de la caja después de la cuenta, como lo deja la escena. */
const GIRO_DE_LA_CAJA = 0.4;
const MEDIO_LADO_DE_LA_CAJA = 1;
/** La caja, al rebotar después del aplastón, llega a esta altura antes de asentarse en 1,6. */
const ALTO_DE_LA_CAJA = 1.67;
const DESTINO = { x: 3, z: -0.75 };

/** Puntos del borde de la tapa, cada 5 cm, para ver si alguno entra en la caja. */
function bordeDeLaTapa(): THREE.Vector3[] {
    const { ancho, alto, fondo } = MEDIDAS_TAPA;
    const puntos: THREE.Vector3[] = [];
    for (const y of [0, alto]) {
        for (let u = -ancho / 2; u <= ancho / 2 + 1e-9; u += 0.05) {
            puntos.push(
                new THREE.Vector3(u, y, -fondo / 2),
                new THREE.Vector3(u, y, fondo / 2),
                new THREE.Vector3(-ancho / 2, y, u),
                new THREE.Vector3(ancho / 2, y, u),
            );
        }
    }

    return puntos;
}

function dentroDeLaCaja(punto: THREE.Vector3): boolean {
    const local = punto.clone().applyAxisAngle(ARRIBA, -GIRO_DE_LA_CAJA);

    return (
        Math.abs(local.x) < MEDIO_LADO_DE_LA_CAJA &&
        Math.abs(local.z) < MEDIO_LADO_DE_LA_CAJA &&
        local.y < ALTO_DE_LA_CAJA
    );
}

function lanzar(giroPropio: number) {
    const tapa = crearTapaVoladora();
    tapa.lanzar({
        posicion: new THREE.Vector3(0, 1.344, 0),
        orientacion: new THREE.Quaternion().setFromAxisAngle(
            ARRIBA,
            GIRO_DE_LA_CAJA,
        ),
        destino: DESTINO,
        subida: 8.6,
        giroPropio,
        inclinacionAlCaer: 0.35,
    });
    const borde = bordeDeLaTapa();
    let entroEnLaCaja = false;
    let hundimientoMaximo = 0;
    let primerGolpe: number | null = null;
    let cuadros = 0;
    while (!tapa.quieta && cuadros < 60 * 10) {
        const golpe = tapa.avanzar(1 / 60);
        cuadros++;
        if (golpe && primerGolpe === null) primerGolpe = golpe.fuerza;
        hundimientoMaximo = Math.min(hundimientoMaximo, tapa.alturaMinima());
        if (borde.some((punto) => dentroDeLaCaja(tapa.enElMundo(punto))))
            entroEnLaCaja = true;
    }

    return {
        tapa,
        segundos: cuadros / 60,
        entroEnLaCaja,
        hundimientoMaximo,
        primerGolpe,
    };
}

describe('TapaVoladora', () => {
    it.each([0, -0.3, 0.3])(
        'flies clear of the box and lies down upright on the snow beside it (spin %f)',
        (giroPropio) => {
            const {
                tapa,
                segundos,
                entroEnLaCaja,
                hundimientoMaximo,
                primerGolpe,
            } = lanzar(giroPropio);

            expect(entroEnLaCaja).toBe(false);
            expect(primerGolpe).toBeGreaterThan(4);
            expect(tapa.quieta).toBe(true);
            expect(segundos).toBeLessThan(4);
            expect(
                ARRIBA.clone().applyQuaternion(tapa.orientacion).y,
            ).toBeGreaterThan(0.99);
            expect(tapa.alturaMinima()).toBeCloseTo(0, 1);
            expect(hundimientoMaximo).toBeGreaterThan(-0.2);
            expect(
                Math.hypot(
                    tapa.centro.x - DESTINO.x,
                    tapa.centro.z - DESTINO.z,
                ),
            ).toBeLessThan(0.8);
        },
    );
});
