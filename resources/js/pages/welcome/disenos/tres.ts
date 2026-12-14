import * as THREE from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { starPath } from './lienzo';

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/**
 * Sala que dan los reflejos de las escenas 3D. Después de three 0.170 la sala viene 3,5 unidades más
 * abajo y el cromo, el vidrio y el piso reflejan más luz: se vuelve a la altura con que se
 * aprobaron los diseños.
 */
export function salaDeReflejos(): RoomEnvironment {
    const sala = new RoomEnvironment();
    sala.position.y = 0;

    return sala;
}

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
    private cursor = 0;

    constructor(cantidad: number, textura: THREE.Texture, tamano: number) {
        this.n = cantidad;
        this.vel = new Float32Array(cantidad * 3);
        this.life = new Float32Array(cantidad);
        this.max = new Float32Array(cantidad);
        this.base = new Float32Array(cantidad * 3);
        // Suma luz como `AdditiveBlending` pero no toca el canal alfa: en un lienzo transparente,
        // una chispa que se apaga no deja un punto oscuro sobre el fondo de la página
        const material = new THREE.PointsMaterial({
            map: textura,
            size: tamano,
            vertexColors: true,
            transparent: true,
            depthWrite: false,
            blending: THREE.CustomBlending,
            blendEquation: THREE.AddEquation,
            blendSrc: THREE.SrcAlphaFactor,
            blendDst: THREE.OneFactor,
            blendSrcAlpha: THREE.ZeroFactor,
            blendDstAlpha: THREE.OneFactor,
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
        color?: readonly [number, number, number],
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
        if (color) {
            this.base.set(color, i * 3);
            return;
        }
        this.base[i * 3] = 1;
        this.base[i * 3 + 1] = azar(0.72, 0.95);
        this.base[i * 3 + 2] = azar(0.3, 0.6);
    }

    /** Suelta `cantidad` chispas desde `centro`, en todas direcciones y un poco hacia arriba. */
    emit(
        centro: THREE.Vector3,
        cantidad: number,
        {
            speed = 3,
            life = [1, 2],
            colors = [[1, 0.85, 0.45]],
            lift = 1,
        }: {
            speed?: number;
            life?: readonly [number, number];
            colors?: readonly (readonly [number, number, number])[];
            lift?: number;
        } = {},
    ): void {
        for (let j = 0; j < cantidad; j++) {
            const u = azar(-1, 1);
            const angulo = azar(0, Math.PI * 2);
            const s = Math.sqrt(1 - u * u);
            const rapidez = speed * azar(0.4, 1);
            const i = this.cursor;
            this.cursor = (this.cursor + 1) % this.n;
            this.spawn(
                i,
                centro.x,
                centro.y,
                centro.z,
                Math.cos(angulo) * s * rapidez,
                u * rapidez + lift,
                Math.sin(angulo) * s * rapidez,
                azar(life[0], life[1]),
                colors[Math.floor(Math.random() * colors.length)],
            );
        }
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

export const UP = new THREE.Vector3(0, 1, 0);
export const DOWN = new THREE.Vector3(0, -1, 0);
/** Objeto auxiliar para armar las matrices de un `InstancedMesh`. */
export const dummy = new THREE.Object3D();

/** Textura de un lienzo ya dibujado, por ejemplo el del número. */
export function textureFromCanvas(
    lienzo: HTMLCanvasElement,
): THREE.CanvasTexture {
    const textura = new THREE.CanvasTexture(lienzo);
    textura.colorSpace = THREE.SRGBColorSpace;
    textura.anisotropy = 8;

    return textura;
}

/** Chispa redonda y suave, sin puntas. */
export const softSparkTex = () =>
    canvasTex(64, 64, (ctx) => {
        const brillo = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
        brillo.addColorStop(0, 'rgba(255,255,255,1)');
        brillo.addColorStop(0.25, 'rgba(255,255,255,.55)');
        brillo.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = brillo;
        ctx.fillRect(0, 0, 64, 64);
    });

/** Degradé vertical: opaco arriba (v = 1), transparente abajo. Sirve para haces de luz. */
export const fadeTex = () =>
    canvasTex(
        8,
        256,
        (ctx, w, h) => {
            const degrade = ctx.createLinearGradient(0, 0, 0, h);
            degrade.addColorStop(0, 'rgba(255,255,255,1)');
            degrade.addColorStop(0.5, 'rgba(255,255,255,.35)');
            degrade.addColorStop(1, 'rgba(255,255,255,0)');
            ctx.fillStyle = degrade;
            ctx.fillRect(0, 0, w, h);
        },
        false,
    );

/** Degradé vertical con los cortes dados, para cielos y fondos. */
export const gradientTex = (cortes: readonly (readonly [number, string])[]) =>
    canvasTex(4, 512, (ctx, w, h) => {
        const degrade = ctx.createLinearGradient(0, 0, 0, h);
        cortes.forEach(([corte, color]) => degrade.addColorStop(corte, color));
        ctx.fillStyle = degrade;
        ctx.fillRect(0, 0, w, h);
    });

export function metal(
    color: THREE.ColorRepresentation,
    roughness = 0.25,
): THREE.MeshStandardMaterial {
    return new THREE.MeshStandardMaterial({ color, metalness: 1, roughness });
}

export function glassMat(
    opciones: THREE.MeshPhysicalMaterialParameters = {},
): THREE.MeshPhysicalMaterial {
    return new THREE.MeshPhysicalMaterial({
        color: 0xffffff,
        metalness: 0,
        roughness: 0.04,
        transparent: true,
        opacity: 0.14,
        clearcoat: 1,
        clearcoatRoughness: 0.05,
        envMapIntensity: 1.8,
        depthWrite: false,
        ...opciones,
    });
}

/** Vidrio en dos pasadas (caras de atrás y de adelante) para que se ordene bien con lo de adentro. */
export function glassPair(
    geometria: THREE.BufferGeometry,
    opciones: THREE.MeshPhysicalMaterialParameters = {},
): THREE.Group {
    const grupo = new THREE.Group();
    const atras = new THREE.Mesh(
        geometria,
        glassMat({ ...opciones, side: THREE.BackSide }),
    );
    const adelante = new THREE.Mesh(
        geometria,
        glassMat({ ...opciones, side: THREE.FrontSide }),
    );
    atras.renderOrder = 1;
    adelante.renderOrder = 5;
    grupo.add(atras, adelante);

    return grupo;
}

/** Brillo de borde (efecto fresnel) para vidrio con luces. */
export function rimMaterial(
    color: THREE.ColorRepresentation,
    intensity = 1.2,
    power = 2.5,
): THREE.ShaderMaterial {
    return new THREE.ShaderMaterial({
        uniforms: {
            color: { value: new THREE.Color(color) },
            intensity: { value: intensity },
            power: { value: power },
        },
        vertexShader:
            'varying vec3 vN; varying vec3 vV; void main() { vec4 mv = modelViewMatrix * vec4(position, 1.0); vN = normalize(normalMatrix * normal); vV = normalize(-mv.xyz); gl_Position = projectionMatrix * mv; }',
        fragmentShader:
            'uniform vec3 color; uniform float intensity; uniform float power; varying vec3 vN; varying vec3 vV; void main() { float f = pow(1.0 - abs(dot(vN, vV)), power); gl_FragColor = vec4(color * f * intensity, f); }',
        transparent: true,
        depthWrite: false,
        blending: THREE.AdditiveBlending,
    });
}

/** Punto de una curva de Bézier cuadrática, en `out`. */
export function bezier(
    out: THREE.Vector3,
    a: THREE.Vector3,
    b: THREE.Vector3,
    c: THREE.Vector3,
    k: number,
): THREE.Vector3 {
    const u = 1 - k;

    return out.set(
        u * u * a.x + 2 * u * k * b.x + k * k * c.x,
        u * u * a.y + 2 * u * k * b.y + k * k * c.y,
        u * u * a.z + 2 * u * k * b.z + k * k * c.z,
    );
}

/** Medidas de los renglones del número escritos con Montserrat a `fontPx`. */
export function layoutText(
    renglones: string[],
    fontPx: number,
    weight = 900,
): { widths: number[]; maxW: number; lineH: number } {
    const ctx = document
        .createElement('canvas')
        .getContext('2d') as CanvasRenderingContext2D;
    ctx.font = `${weight} ${fontPx}px Montserrat, sans-serif`;
    const widths = renglones.map((renglon) => ctx.measureText(renglon).width);

    return { widths, maxW: Math.max(...widths), lineH: fontPx * 1.08 };
}
