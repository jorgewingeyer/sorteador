import * as THREE from 'three';
import { textureFromCanvas } from '../tres';

/** Cilindro acostado (eje x, largo 1) con coordenadas de textura a lo largo y alrededor. */
function capsuleMiddle(radio: number): THREE.CylinderGeometry {
    const geometria = new THREE.CylinderGeometry(radio, radio, 1, 72, 1, true);
    geometria.rotateZ(-Math.PI / 2);
    const pos = geometria.attributes.position;
    const uv = geometria.attributes.uv;
    for (let i = 0; i < pos.count; i++)
        uv.setXY(
            i,
            pos.getX(i) + 0.5,
            0.5 + Math.atan2(pos.getY(i), pos.getZ(i)) / Math.PI,
        );

    return geometria;
}

/** Bolilla ganadora que se estira como una cápsula con el número en la franja del medio. */
export interface Capsula {
    group: THREE.Group;
    left: THREE.Mesh;
    right: THREE.Mesh;
    middle: THREE.Group;
    labelMat: THREE.MeshBasicMaterial;
    /** Largo de la franja del medio, en el tamaño de la bolilla. */
    L: number;
    r: number;
}

export function makeCapsule(
    texto: string,
    color: THREE.ColorRepresentation,
    r: number,
): Capsula {
    const F = 300;
    const Hc = 512;
    const medir = document
        .createElement('canvas')
        .getContext('2d') as CanvasRenderingContext2D;
    medir.font = `900 ${F}px Montserrat, sans-serif`;
    const Wc = Math.ceil(medir.measureText(texto).width + 220);
    const lienzo = document.createElement('canvas');
    lienzo.width = Wc;
    lienzo.height = Hc;
    const ctx = lienzo.getContext('2d') as CanvasRenderingContext2D;
    ctx.font = `900 ${F}px Montserrat, sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#060a24';
    ctx.fillText(texto, Wc / 2, Hc / 2 + F * 0.03);
    const L = (1.23 * r * Wc) / (0.72 * F);

    const cascara = new THREE.MeshPhysicalMaterial({
        color,
        roughness: 0.18,
        clearcoat: 1,
        clearcoatRoughness: 0.08,
    });
    const group = new THREE.Group();
    const left = new THREE.Mesh(
        new THREE.SphereGeometry(r, 48, 32, -Math.PI / 2, Math.PI),
        cascara,
    );
    const right = new THREE.Mesh(
        new THREE.SphereGeometry(r, 48, 32, Math.PI / 2, Math.PI),
        cascara,
    );
    const middle = new THREE.Group();
    middle.add(
        new THREE.Mesh(
            capsuleMiddle(r),
            new THREE.MeshBasicMaterial({ color: 0xdfe6f2 }),
        ),
    );
    const labelMat = new THREE.MeshBasicMaterial({
        map: textureFromCanvas(lienzo),
        transparent: true,
        opacity: 0,
        depthWrite: false,
    });
    middle.add(new THREE.Mesh(capsuleMiddle(r * 1.004), labelMat));
    middle.scale.x = 0.0001;
    group.add(left, right, middle);

    return { group, left, right, middle, labelMat, L, r };
}
