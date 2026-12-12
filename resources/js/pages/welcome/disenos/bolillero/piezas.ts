import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { UP, canvasTex, layoutText, metal, textureFromCanvas } from '../tres';

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/** Madera con vetas onduladas. */
export function woodTexture(base = '#6b3d1a'): THREE.CanvasTexture {
    const textura = canvasTex(512, 512, (ctx, w, h) => {
        ctx.fillStyle = base;
        ctx.fillRect(0, 0, w, h);
        for (let i = 0; i < 90; i++) {
            ctx.strokeStyle = `rgba(${azar(10, 40) | 0},${azar(4, 18) | 0},0,${azar(0.08, 0.28)})`;
            ctx.lineWidth = azar(1, 4);
            ctx.beginPath();
            const y = azar(0, h);
            ctx.moveTo(0, y);
            for (let x = 0; x <= w; x += 32)
                ctx.lineTo(x, y + Math.sin(x * 0.01 + i) * azar(2, 8));
            ctx.stroke();
        }
    });
    textura.wrapS = textura.wrapT = THREE.RepeatWrapping;

    return textura;
}

/** Varilla cilíndrica de `a` a `b`. */
export function rodBetween(
    a: THREE.Vector3,
    b: THREE.Vector3,
    radio: number,
    material: THREE.Material,
): THREE.Mesh {
    const direccion = new THREE.Vector3().subVectors(b, a);
    const varilla = new THREE.Mesh(
        new THREE.CylinderGeometry(radio, radio, direccion.length(), 14),
        material,
    );
    varilla.position.copy(a).addScaledVector(direccion, 0.5);
    varilla.quaternion.setFromUnitVectors(UP, direccion.normalize());
    varilla.castShadow = true;

    return varilla;
}

/** Cartel de bronce con el número: ancho 1 y alto `h`. */
export function makePlaque(renglones: string[]): {
    group: THREE.Group;
    w: number;
    h: number;
} {
    const fontPx = 250;
    const { maxW, lineH } = layoutText(renglones, fontPx);
    const w = Math.round(Math.max(maxW + 300, 1300));
    const h = Math.round(lineH * renglones.length + 280);
    const lienzo = document.createElement('canvas');
    lienzo.width = w;
    lienzo.height = h;
    const ctx = lienzo.getContext('2d') as CanvasRenderingContext2D;
    const marco = ctx.createLinearGradient(0, 0, w, h);
    marco.addColorStop(0, '#7a4e12');
    marco.addColorStop(0.3, '#f6d488');
    marco.addColorStop(0.55, '#b9832b');
    marco.addColorStop(0.75, '#fff0c2');
    marco.addColorStop(1, '#8a5a18');
    ctx.fillStyle = marco;
    ctx.beginPath();
    ctx.roundRect(0, 0, w, h, 60);
    ctx.fill();
    const interior = ctx.createRadialGradient(
        w / 2,
        h / 2,
        0,
        w / 2,
        h / 2,
        w * 0.6,
    );
    interior.addColorStop(0, '#fbf3dd');
    interior.addColorStop(1, '#eedcb0');
    ctx.fillStyle = interior;
    ctx.beginPath();
    ctx.roundRect(46, 46, w - 92, h - 92, 36);
    ctx.fill();
    ctx.strokeStyle = '#a8752a';
    ctx.lineWidth = 4;
    ctx.beginPath();
    ctx.roundRect(68, 68, w - 136, h - 136, 24);
    ctx.stroke();
    for (const [x, y] of [
        [23, 23],
        [w - 23, 23],
        [23, h - 23],
        [w - 23, h - 23],
    ]) {
        ctx.fillStyle = '#5a3a0c';
        ctx.beginPath();
        ctx.arc(x, y, 9, 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.font = `900 ${fontPx}px Montserrat, sans-serif`;
    const arriba = (h - lineH * renglones.length) / 2;
    renglones.forEach((renglon, i) => {
        const y = arriba + lineH * (i + 0.5) + fontPx * 0.04;
        ctx.fillStyle = 'rgba(255,248,225,.9)';
        ctx.fillText(renglon, w / 2, y + 4);
        ctx.fillStyle = '#2b1606';
        ctx.fillText(renglon, w / 2, y);
    });

    const group = new THREE.Group();
    const H = h / w;
    group.add(
        new THREE.Mesh(
            new THREE.PlaneGeometry(1, H),
            new THREE.MeshBasicMaterial({
                map: textureFromCanvas(lienzo),
                toneMapped: false,
                transparent: true,
            }),
        ),
    );
    const dorso = new THREE.Mesh(
        new RoundedBoxGeometry(1, H, 0.03, 2, 0.01),
        metal(0xb9832b, 0.35),
    );
    dorso.position.z = -0.018;
    group.add(dorso);

    return { group, w: 1, h: H };
}

/** La bolilla ganadora: dos mitades de marfil con una franja bordó, que se abren. */
export function makeHeroBall(r: number): {
    group: THREE.Group;
    top: THREE.Group;
    bottom: THREE.Group;
    materials: THREE.MeshPhysicalMaterial[];
} {
    const marfil = new THREE.MeshPhysicalMaterial({
        color: 0xf6ead0,
        roughness: 0.3,
        clearcoat: 0.8,
        clearcoatRoughness: 0.2,
        transparent: true,
    });
    const franja = new THREE.MeshPhysicalMaterial({
        color: 0x9a1e24,
        roughness: 0.35,
        clearcoat: 0.6,
        transparent: true,
        side: THREE.DoubleSide,
    });
    const group = new THREE.Group();
    const top = new THREE.Group();
    const bottom = new THREE.Group();
    top.add(
        new THREE.Mesh(
            new THREE.SphereGeometry(r, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2),
            marfil,
        ),
    );
    bottom.add(
        new THREE.Mesh(
            new THREE.SphereGeometry(
                r,
                40,
                20,
                0,
                Math.PI * 2,
                Math.PI / 2,
                Math.PI / 2,
            ),
            marfil,
        ),
    );
    const alto = r * 0.32;
    const franjaArriba = new THREE.Mesh(
        new THREE.CylinderGeometry(r * 1.01, r * 1.01, alto, 48, 1, true),
        franja,
    );
    franjaArriba.position.y = alto / 2;
    top.add(franjaArriba);
    const franjaAbajo = franjaArriba.clone();
    franjaAbajo.position.y = -alto / 2;
    bottom.add(franjaAbajo);
    group.add(top, bottom);
    group.traverse((objeto) => {
        if ((objeto as THREE.Mesh).isMesh) objeto.castShadow = true;
    });

    return { group, top, bottom, materials: [marfil, franja] };
}
