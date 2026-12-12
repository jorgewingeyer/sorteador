import * as THREE from 'three';
import { starPath } from './lienzo';

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/** Textura dibujada en un lienzo 2D. */
export function canvasTex(
    w: number,
    h: number,
    dibujar: (ctx: CanvasRenderingContext2D, w: number, h: number) => void,
    srgb = true,
): THREE.CanvasTexture {
    const lienzo = document.createElement('canvas');
    lienzo.width = w;
    lienzo.height = h;
    dibujar(lienzo.getContext('2d') as CanvasRenderingContext2D, w, h);
    const textura = new THREE.CanvasTexture(lienzo);
    textura.colorSpace = srgb ? THREE.SRGBColorSpace : THREE.NoColorSpace;
    textura.anisotropy = 4;

    return textura;
}

/** Punto de luz difuso, para luces, copos y destellos. */
export const radialTex = () =>
    canvasTex(64, 64, (ctx, w, h) => {
        const brillo = ctx.createRadialGradient(
            w / 2,
            h / 2,
            0,
            w / 2,
            h / 2,
            w / 2,
        );
        brillo.addColorStop(0, 'rgba(255,255,255,1)');
        brillo.addColorStop(0.35, 'rgba(255,255,255,.85)');
        brillo.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = brillo;
        ctx.fillRect(0, 0, w, h);
    });

/** Chispa con forma de estrella de 4 puntas. */
export const sparkTex = () =>
    canvasTex(64, 64, (ctx, w, h) => {
        const brillo = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
        brillo.addColorStop(0, 'rgba(255,255,255,1)');
        brillo.addColorStop(0.25, 'rgba(255,255,255,.55)');
        brillo.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = brillo;
        ctx.fillRect(0, 0, w, h);
        ctx.fillStyle = '#fff';
        starPath(ctx, 32, 32, 28, 6, 4);
        ctx.fill();
    });

/** Degradé vertical de opaco a transparente, para haces de luz. */
export const verticalFade = (w: number, h: number, medio: number) =>
    canvasTex(
        w,
        h,
        (ctx) => {
            const degrade = ctx.createLinearGradient(0, h, 0, 0);
            degrade.addColorStop(0, 'rgba(255,255,255,1)');
            degrade.addColorStop(medio, 'rgba(255,255,255,.4)');
            degrade.addColorStop(1, 'rgba(255,255,255,0)');
            ctx.fillStyle = degrade;
            ctx.fillRect(0, 0, w, h);
        },
        false,
    );

/** Nube de `cantidad` puntos; `ubicar` da la posición de cada uno. */
export function makePoints(
    cantidad: number,
    material: THREE.PointsMaterial,
    ubicar: (i: number, v: THREE.Vector3) => void,
): THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial> {
    const geometria = new THREE.BufferGeometry();
    const posiciones = new Float32Array(cantidad * 3);
    const v = new THREE.Vector3();
    for (let i = 0; i < cantidad; i++) {
        ubicar(i, v);
        posiciones.set([v.x, v.y, v.z], i * 3);
    }
    geometria.setAttribute(
        'position',
        new THREE.BufferAttribute(posiciones, 3),
    );
    if (material.vertexColors)
        geometria.setAttribute(
            'color',
            new THREE.BufferAttribute(new Float32Array(cantidad * 3), 3),
        );
    const puntos = new THREE.Points(geometria, material);
    puntos.frustumCulled = false;

    return puntos;
}

/** Chispas con velocidad, gravedad y vida propia. */
export class Sparks {
    readonly n: number;
    readonly points: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private readonly vel: Float32Array;
    private readonly life: Float32Array;
    private readonly max: Float32Array;
    private readonly base: Float32Array;

    constructor(cantidad: number, textura: THREE.Texture, tamano: number) {
        this.n = cantidad;
        this.vel = new Float32Array(cantidad * 3);
        this.life = new Float32Array(cantidad);
        this.max = new Float32Array(cantidad);
        this.base = new Float32Array(cantidad * 3);
        const material = new THREE.PointsMaterial({
            map: textura,
            size: tamano,
            vertexColors: true,
            transparent: true,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        });
        this.points = makePoints(cantidad, material, (_, v) =>
            v.set(0, -20, 0),
        );
    }

    spawn(
        i: number,
        x: number,
        y: number,
        z: number,
        vx: number,
        vy: number,
        vz: number,
        vida: number,
    ): void {
        const p = this.points.geometry.attributes.position
            .array as Float32Array;
        p[i * 3] = x;
        p[i * 3 + 1] = y;
        p[i * 3 + 2] = z;
        this.vel[i * 3] = vx;
        this.vel[i * 3 + 1] = vy;
        this.vel[i * 3 + 2] = vz;
        this.life[i] = vida;
        this.max[i] = vida;
        this.base[i * 3] = 1;
        this.base[i * 3 + 1] = azar(0.72, 0.95);
        this.base[i * 3 + 2] = azar(0.3, 0.6);
    }

    update(dt: number, gravedad: number): void {
        const p = this.points.geometry.attributes.position
            .array as Float32Array;
        const c = this.points.geometry.attributes.color.array as Float32Array;
        for (let i = 0; i < this.n; i++) {
            if (this.life[i] <= 0) {
                c[i * 3] = c[i * 3 + 1] = c[i * 3 + 2] = 0;
                continue;
            }
            this.life[i] -= dt;
            this.vel[i * 3 + 1] -= gravedad * dt;
            for (let k = 0; k < 3; k++) {
                this.vel[i * 3 + k] *= 0.985;
                p[i * 3 + k] += this.vel[i * 3 + k] * dt;
            }
            const apagado = Math.max(
                0,
                Math.min(1, this.life[i] / (this.max[i] * 0.5)),
            );
            for (let k = 0; k < 3; k++)
                c[i * 3 + k] = this.base[i * 3 + k] * apagado;
        }
        this.points.geometry.attributes.position.needsUpdate = true;
        this.points.geometry.attributes.color.needsUpdate = true;
    }
}

/** Libera geometrías, materiales, texturas y el contexto WebGL de una escena. */
export function liberar(
    escena: THREE.Object3D,
    renderer: THREE.WebGLRenderer | null,
): void {
    escena.traverse((objeto) => {
        const malla = objeto as THREE.Mesh;
        malla.geometry?.dispose();
        const materiales = malla.material
            ? Array.isArray(malla.material)
                ? malla.material
                : [malla.material]
            : [];
        materiales.forEach((material) => {
            Object.values(material).forEach((valor) => {
                if (valor instanceof THREE.Texture) valor.dispose();
            });
            material.dispose();
        });
    });
    renderer?.dispose();
    renderer?.forceContextLoss();
}

/** Vuelve a compilar los materiales, por ejemplo después de apagar las sombras. */
export function recompilar(escena: THREE.Object3D): void {
    escena.traverse((objeto) => {
        const malla = objeto as THREE.Mesh;
        const materiales = malla.material
            ? Array.isArray(malla.material)
                ? malla.material
                : [malla.material]
            : [];
        materiales.forEach((material) => {
            material.needsUpdate = true;
        });
    });
}
