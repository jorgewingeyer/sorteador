import * as THREE from 'three';
import { canvasTex } from '../tres';

/** Papel doblado en forma de carpita, como los papelitos de una urna. */
export function foldedPaperGeometry(
    w: number,
    d: number,
    lift: number,
): THREE.BufferGeometry {
    const hw = w / 2;
    const hd = d / 2;
    const y = lift / 2;
    const yb = -lift / 2;
    // prettier-ignore
    const posiciones = [
        -hw, y, 0, hw, y, 0, hw, yb, hd,
        -hw, y, 0, hw, yb, hd, -hw, yb, hd,
        -hw, y, 0, hw, yb, -hd, hw, y, 0,
        -hw, y, 0, -hw, yb, -hd, hw, yb, -hd,
    ];
    const geometria = new THREE.BufferGeometry();
    geometria.setAttribute(
        'position',
        new THREE.Float32BufferAttribute(posiciones, 3),
    );
    geometria.computeVertexNormals();

    return geometria;
}

/** Media hoja del papel ganador: la de arriba gira sobre la bisagra del medio. */
export function halfPlane(
    w: number,
    h: number,
    arriba: boolean,
): THREE.PlaneGeometry {
    const geometria = new THREE.PlaneGeometry(w, h / 2);
    geometria.translate(0, arriba ? h / 4 : -h / 4, 0);
    const uv = geometria.attributes.uv;
    for (let i = 0; i < uv.count; i++)
        uv.setY(i, (arriba ? 0.5 : 0) + uv.getY(i) * 0.5);

    return geometria;
}

/** Aro de luz suave: transparente en el centro, brillante cerca del borde. */
export const ringGlowTex = (desde = 0.55, pico = 0.69) =>
    canvasTex(256, 256, (ctx, w, h) => {
        const aro = ctx.createRadialGradient(
            w / 2,
            h / 2,
            0,
            w / 2,
            h / 2,
            w / 2,
        );
        aro.addColorStop(0, 'rgba(255,255,255,0)');
        aro.addColorStop(desde, 'rgba(255,255,255,0)');
        aro.addColorStop(pico, 'rgba(255,255,255,1)');
        aro.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = aro;
        ctx.fillRect(0, 0, w, h);
    });

/** Máscara circular para que el piso se desvanezca hacia los bordes. */
export const radialAlpha = (interior = 0.55) =>
    canvasTex(
        256,
        256,
        (ctx, w, h) => {
            const degrade = ctx.createRadialGradient(
                w / 2,
                h / 2,
                0,
                w / 2,
                h / 2,
                w / 2,
            );
            degrade.addColorStop(0, '#fff');
            degrade.addColorStop(interior, '#bbb');
            degrade.addColorStop(1, '#000');
            ctx.fillStyle = degrade;
            ctx.fillRect(0, 0, w, h);
        },
        false,
    );

/**
 * Estudio de luces que se refleja en el metal y el cristal: arriba blanco, rosa a la izquierda,
 * celeste a la derecha. Se libera todo salvo la textura que devuelve.
 */
export function studioEnvironment(
    renderer: THREE.WebGLRenderer,
): THREE.Texture {
    const estudio = new THREE.Scene();
    estudio.add(
        new THREE.Mesh(
            new THREE.SphereGeometry(20, 32, 16),
            new THREE.MeshBasicMaterial({
                color: 0x12061f,
                side: THREE.BackSide,
            }),
        ),
    );
    const panel = (
        w: number,
        h: number,
        color: string,
        intensidad: number,
        posicion: [number, number, number],
    ) => {
        const malla = new THREE.Mesh(
            new THREE.PlaneGeometry(w, h),
            new THREE.MeshBasicMaterial({
                color: new THREE.Color(color).multiplyScalar(intensidad),
                side: THREE.DoubleSide,
            }),
        );
        malla.position.set(...posicion);
        malla.lookAt(0, 2, 0);
        estudio.add(malla);
    };
    panel(14, 4, '#ffffff', 2.4, [0, 12, 2]);
    panel(5, 12, '#ff6fd8', 1.8, [-11, 3, 2]);
    panel(5, 12, '#6fe3ff', 1.8, [11, 3, 2]);
    panel(18, 1.2, '#ffffff', 1.6, [0, 4, 12]);
    panel(10, 3, '#b98aff', 0.9, [0, 5, -12]);
    const generador = new THREE.PMREMGenerator(renderer);
    const textura = generador.fromScene(estudio, 0.02).texture;
    generador.dispose();
    estudio.traverse((objeto) => {
        const malla = objeto as THREE.Mesh;
        malla.geometry?.dispose();
        (malla.material as THREE.Material | undefined)?.dispose();
    });

    return textura;
}

/** Rectángulo de esquinas redondeadas, centrado. */
function roundedRect<T extends THREE.Path>(path: T, w: number, r: number): T {
    const x = -w / 2;
    const y = -w / 2;
    path.moveTo(x + r, y);
    path.lineTo(x + w - r, y);
    path.quadraticCurveTo(x + w, y, x + w, y + r);
    path.lineTo(x + w, y + w - r);
    path.quadraticCurveTo(x + w, y + w, x + w - r, y + w);
    path.lineTo(x + r, y + w);
    path.quadraticCurveTo(x, y + w, x, y + w - r);
    path.lineTo(x, y + r);
    path.quadraticCurveTo(x, y, x + r, y);

    return path;
}

/** Línea de luz que recorre el contorno de la urna. */
export function ledFrame(
    w: number,
    r: number,
    grosor: number,
    profundidad: number,
): THREE.ExtrudeGeometry {
    const forma = roundedRect(new THREE.Shape(), w, r);
    forma.holes.push(
        roundedRect(
            new THREE.Path(),
            w - 2 * grosor,
            Math.max(0.01, r - grosor),
        ),
    );
    const geometria = new THREE.ExtrudeGeometry(forma, {
        depth: profundidad,
        bevelEnabled: false,
        curveSegments: 10,
    });
    geometria.rotateX(-Math.PI / 2);

    return geometria;
}

/** Estrella de cuatro puntas. */
export function star(
    ctx: CanvasRenderingContext2D,
    cx: number,
    cy: number,
    R: number,
    r: number,
): void {
    ctx.beginPath();
    for (let i = 0; i < 8; i++) {
        const a = -Math.PI / 2 + (i * Math.PI) / 4;
        const radio = i % 2 ? r : R;
        ctx.lineTo(cx + Math.cos(a) * radio, cy + Math.sin(a) * radio);
    }
    ctx.closePath();
    ctx.fill();
}

/** Dibuja el emblema esmerilado del frente de la urna. */
export function drawEmblem(
    ctx: CanvasRenderingContext2D,
    w: number,
    h: number,
): void {
    ctx.clearRect(0, 0, w, h);
    ctx.strokeStyle = '#fff';
    ctx.fillStyle = '#fff';
    ctx.lineWidth = 7;
    ctx.beginPath();
    ctx.arc(w / 2, h / 2, 232, 0, Math.PI * 2);
    ctx.stroke();
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.arc(w / 2, h / 2, 210, 0, Math.PI * 2);
    ctx.stroke();
    star(ctx, w / 2, h / 2 - 34, 118, 24);
    star(ctx, w / 2 + 108, h / 2 - 118, 32, 7);
    star(ctx, w / 2 - 104, h / 2 + 30, 20, 5);
    ctx.font = '700 44px Montserrat, sans-serif';
    ctx.letterSpacing = '16px';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('SORTEO', w / 2 + 8, h / 2 + 138);
}
