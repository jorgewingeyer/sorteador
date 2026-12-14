import * as THREE from 'three';
import type { Escena } from '../escena';
import { Escena3D } from '../escena3d';
import {
    Sound,
    fanfare,
    noiseHit,
    noiseLoop,
    sfx,
    tone,
    whoosh,
} from '../sonido';
import {
    Sparks,
    UP,
    bezier,
    dummy,
    glassPair,
    gradientTex,
    metal,
    rimMaterial,
    softSparkTex,
} from '../tres';
import { makeCapsule, type Capsula } from './capsula';
import { textoDeLaCapsula } from './texto';

type Color = readonly [number, number, number];

const azar = (min: number, max: number) => min + Math.random() * (max - min);

const NEON_C = new THREE.Color('#22e3ff');
const NEON_M = new THREE.Color('#ff2bd6');
const COLORES = [
    '#ff3b3b',
    '#ffd23b',
    '#3b8bff',
    '#3bff7a',
    '#ff8a2b',
    '#ff4fd8',
    '#ffffff',
    '#a35bff',
];
const CHISPAS_NEON: readonly Color[] = [
    [0.4, 2.4, 2.8],
    [2.6, 0.5, 2.3],
    [2.4, 2.4, 2.4],
];
const BOLILLAS = 36;
/** Radio de cada bolilla y de la esfera, y centro de la esfera. */
const r = 0.22;
const R = 1.75;
const C = new THREE.Vector3(0, 2.8, 0);
/** Pared de luces del estudio. */
const COLUMNAS = 70;
const FILAS = 22;

interface Aro {
    malla: THREE.Mesh<THREE.TorusGeometry, THREE.MeshBasicMaterial>;
    color: THREE.Color;
    fase: number;
}

/**
 * Máquina de aire: una esfera de vidrio con bolillas de colores sin número que el aire hace
 * saltar, frente a una pared de luces. Con el resultado sube una bolilla por el tubo, vuela hacia
 * el público y se estira como una cápsula con el número.
 */
class Maquina extends Escena3D {
    private aros: Aro[] = [];
    private pared!: THREE.InstancedMesh;
    private readonly luces = { boost: 0.7, speed: 1 };
    private bolillas!: THREE.InstancedMesh;
    private readonly p = new Float32Array(BOLILLAS * 3);
    private readonly v = new Float32Array(BOLILLAS * 3);
    private readonly aire = { level: 0.3 };
    private arribaDelTubo = 0;
    private chispas!: Sparks;
    private capsula: { grupo: THREE.Group; reposo: THREE.Vector3 } | null =
        null;
    private readonly color = new THREE.Color();

    constructor() {
        super({
            fov: 35,
            exposicion: 0.95,
            resplandor: [0.55, 0.4, 0.9],
            opaco: true,
            sombras: false,
            entorno: true,
        });
    }

    cuenta(valor: number): void {
        this.sorteando = true;
        this.ruido ??= noiseLoop({ type: 'bandpass', freq: 500, q: 0.6 });
        if (valor > 0) {
            const k = 3 - valor;
            this.animador.animar(this.aire, {
                level: [0.55, 0.8, 1.0][k],
                duration: 350,
                ease: 'outQuad',
            });
            this.animador.animar(this.luces, {
                boost: 0.9 + k * 0.2,
                speed: 1.4 + k * 0.6,
                duration: 400,
            });
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            sfx((t) => {
                tone([440, 554.37, 659.25][k], t, {
                    vol: 0.12,
                    decay: 0.5,
                    type: 'square',
                    dest: this.bus,
                });
                tone([880, 1108.7, 1318.5][k], t, {
                    vol: 0.05,
                    decay: 0.4,
                    dest: this.bus,
                });
            });
            return;
        }

        // ¡YA!: el aire sopla fuerte y la pared se enciende
        this.animador.animar(this.aire, { level: 1.35, duration: 300 });
        this.animador.animar(this.luces, {
            boost: 1.6,
            speed: 3.4,
            duration: 300,
        });
        sfx((t) => {
            whoosh(t, 1.0, 200, 3000, 0.14);
            tone(880, t, { vol: 0.12, decay: 0.8, type: 'square' });
        });
    }

    async revelar(carton: string): Promise<void> {
        Sound.fade(this.bus, 200);
        await this.tipografiaLista();
        if (!this.renderer) return;

        const capsula: Capsula = makeCapsule(
            textoDeLaCapsula(carton),
            COLORES[Math.floor(Math.random() * 6)],
            r,
        );
        const distancia = 6;
        const vista = this.tamanoVisible(distancia);
        const destino = this.puntoEnPantalla(0, 0, distancia);
        const S = Math.min(
            (0.86 * vista.w) / (capsula.L + 2 * capsula.r),
            (0.33 * vista.h) / (2 * capsula.r),
        );
        const g = capsula.group;
        g.position.set(0, C.y + R - r - 0.1, 0);
        this.scene.add(g);

        // Sube por el tubo
        this.animador.animar(this.aire, { level: 0.35, duration: 900 });
        this.animador.animar(this.luces, {
            boost: 0.9,
            speed: 1.2,
            duration: 900,
        });
        sfx((t) => whoosh(t, 0.6, 300, 3500, 0.12));
        await this.animador.jugar(g.position, {
            y: this.arribaDelTubo + 0.35,
            duration: 520,
            ease: 'inOutQuad',
        });
        if (!this.renderer) return;

        // Se corta el aire y la bolilla vuela hacia la cámara
        this.ruido?.stop();
        this.ruido = null;
        const desde = g.position.clone();
        const control = new THREE.Vector3(
            0,
            desde.y + 1.4,
            (desde.z + destino.z) / 2,
        );
        const q0 = g.quaternion.clone();
        const q1 = this.camera.quaternion.clone();
        const vuelta = new THREE.Quaternion();
        const vuelo = { k: 0 };
        sfx((t) => whoosh(t, 0.85, 600, 2400, 0.1));
        await this.animador.jugar(vuelo, {
            k: 1,
            duration: 850,
            ease: 'inOutCubic',
            onUpdate: () => {
                bezier(g.position, desde, control, destino, vuelo.k);
                g.scale.setScalar(1 + (S - 1) * vuelo.k);
                g.quaternion.slerpQuaternions(q0, q1, vuelo.k);
                vuelta.setFromAxisAngle(UP, (1 - vuelo.k) * Math.PI * 3);
                g.quaternion.multiply(vuelta);
            },
        });
        if (!this.renderer) return;

        // Se estira como una cápsula y muestra el número
        sfx((t) => {
            tone(330, t, { vol: 0.08, decay: 0.5, type: 'sawtooth' });
            tone(660, t + 0.12, { vol: 0.06, decay: 0.5, type: 'square' });
            fanfare(t + 0.3, 659.25, 0.1);
        });
        this.animador.animar(this.luces, {
            boost: 1.8,
            duration: 200,
            onComplete: () =>
                this.animador.animar(this.luces, { boost: 1, duration: 900 }),
        });
        this.animador.animar(capsula.left.position, {
            x: -capsula.L / 2,
            duration: 520,
            ease: 'outBack(1.1)',
        });
        this.animador.animar(capsula.right.position, {
            x: capsula.L / 2,
            duration: 520,
            ease: 'outBack(1.1)',
        });
        await this.animador.jugar(capsula.middle.scale, {
            x: capsula.L,
            duration: 520,
            ease: 'outBack(1.1)',
        });
        if (!this.renderer) return;
        this.chispas.emit(destino, 220, {
            speed: 3.6,
            life: [0.8, 1.6],
            colors: CHISPAS_NEON,
            lift: 0.8,
        });
        await this.animador.jugar(capsula.labelMat, {
            opacity: 1,
            duration: 260,
        });
        this.capsula = { grupo: g, reposo: g.position.clone() };
        this.sorteando = false;
        await this.animador.esperar(150);
    }

    protected armar(): void {
        const scene = this.scene;
        scene.background = gradientTex([
            [0, '#06030f'],
            [0.55, '#0d0622'],
            [1, '#020106'],
        ]);
        Object.assign(this.cam, { y: 3.7, z: 12.8, ly: 3.15 });
        scene.add(new THREE.HemisphereLight(0x9fe8ff, 0x1a0624, 0.4));
        const principal = new THREE.DirectionalLight(0xffffff, 1.6);
        principal.position.set(2, 10, 8);
        scene.add(principal);
        const celeste = new THREE.PointLight(0x22e3ff, 40, 0, 2);
        celeste.position.set(-4.5, 3.5, 2.5);
        const magenta = new THREE.PointLight(0xff2bd6, 40, 0, 2);
        magenta.position.set(4.5, 3.5, 2.5);
        scene.add(celeste, magenta);

        const piso = new THREE.Mesh(
            new THREE.PlaneGeometry(80, 80),
            new THREE.MeshStandardMaterial({
                color: 0x07060d,
                roughness: 0.2,
                metalness: 0.8,
                envMapIntensity: 0.18,
            }),
        );
        piso.rotation.x = -Math.PI / 2;
        scene.add(piso);
        const datos: [number, THREE.Color][] = [
            [2.3, NEON_C],
            [3.0, NEON_M],
            [3.7, NEON_C],
        ];
        this.aros = datos.map(([radio, color], i) => {
            const malla = new THREE.Mesh(
                new THREE.TorusGeometry(radio, 0.03, 8, 160),
                new THREE.MeshBasicMaterial({
                    color: color.clone().multiplyScalar(2.2),
                }),
            );
            malla.rotation.x = Math.PI / 2;
            malla.position.y = 0.02;
            scene.add(malla);

            return { malla, color, fase: i * 1.3 };
        });

        this.armarPared();
        const cromo = metal(0xcfd8e6, 0.15);
        this.armarPedestal(cromo);
        this.armarEsfera(cromo);
        this.armarBolillas();

        this.chispas = new Sparks(240, softSparkTex(), 0.15);
        scene.add(this.chispas.points);
    }

    protected actualizar(dt: number, t: number): void {
        const pasos = 3;
        for (let s = 0; s < pasos; s++) this.moverBolillas(dt / pasos);
        for (let i = 0; i < BOLILLAS; i++) {
            dummy.position.set(
                this.p[i * 3],
                this.p[i * 3 + 1],
                this.p[i * 3 + 2],
            );
            dummy.rotation.set(0, 0, 0);
            dummy.updateMatrix();
            this.bolillas.setMatrixAt(i, dummy.matrix);
        }
        this.bolillas.instanceMatrix.needsUpdate = true;

        // Pared de luces: ondas en celeste y magenta
        const velocidad = this.luces.speed;
        const encendidas = this.pared.count;
        for (let indice = 0; indice < encendidas; indice++) {
            const j = Math.floor(indice / COLUMNAS);
            const i = indice % COLUMNAS;
            const mezcla =
                0.5 + 0.5 * Math.sin(i * 0.22 + t * 0.6 * velocidad + j * 0.05);
            const onda = Math.pow(
                0.5 + 0.5 * Math.sin(i * 0.13 - j * 0.45 + t * 1.6 * velocidad),
                4,
            );
            this.color
                .copy(NEON_C)
                .lerp(NEON_M, mezcla)
                .multiplyScalar((0.05 + 0.75 * onda) * this.luces.boost * 1.15);
            this.pared.setColorAt(indice, this.color);
        }
        if (this.pared.instanceColor)
            this.pared.instanceColor.needsUpdate = true;
        for (const aro of this.aros) {
            const k = 1.4 + 1.0 * Math.sin(t * 2 * velocidad + aro.fase);
            aro.malla.material.color
                .copy(aro.color)
                .multiplyScalar(k * this.luces.boost);
        }

        this.ruido?.set(
            0.02 + this.aire.level * 0.12,
            300 + this.aire.level * 700,
        );
        if (this.capsula)
            this.capsula.grupo.position.y =
                this.capsula.reposo.y + Math.sin(t * 1.5) * 0.03;
        this.chispas.update(dt, 2.2);
    }

    /** Modo liviano: la mitad de las luces de la pared. La base apaga el resplandor. */
    protected aliviarEscena(): void {
        this.pared.count = (COLUMNAS * FILAS) / 2;
    }

    private armarPared(): void {
        this.pared = new THREE.InstancedMesh(
            new THREE.PlaneGeometry(0.2, 0.2),
            new THREE.MeshBasicMaterial(),
            COLUMNAS * FILAS,
        );
        for (let j = 0; j < FILAS; j++) {
            for (let i = 0; i < COLUMNAS; i++) {
                dummy.position.set(-13.8 + i * 0.4, 0.5 + j * 0.4, -9);
                dummy.rotation.set(0, 0, 0);
                dummy.updateMatrix();
                this.pared.setMatrixAt(j * COLUMNAS + i, dummy.matrix);
                this.pared.setColorAt(j * COLUMNAS + i, NEON_C);
            }
        }
        this.scene.add(this.pared);
    }

    private aroDeNeon(radio: number, y: number, color: THREE.Color): void {
        const aro = new THREE.Mesh(
            new THREE.TorusGeometry(radio, 0.035, 8, 96),
            new THREE.MeshBasicMaterial({
                color: color.clone().multiplyScalar(2.5),
            }),
        );
        aro.rotation.x = Math.PI / 2;
        aro.position.y = y;
        this.scene.add(aro);
    }

    /** Pedestal cromado con aros de neón. */
    private armarPedestal(cromo: THREE.Material): void {
        const pedestal = new THREE.Mesh(
            new THREE.CylinderGeometry(1.05, 1.35, 1.0, 64),
            cromo,
        );
        pedestal.position.y = 0.5;
        this.scene.add(pedestal);
        this.aroDeNeon(1.07, 1.0, NEON_C);
        this.aroDeNeon(1.37, 0.05, NEON_M);
    }

    /** Esfera de vidrio, tubo de salida y rejilla de aire. */
    private armarEsfera(cromo: THREE.Material): void {
        const esfera = glassPair(new THREE.SphereGeometry(R, 64, 48), {
            color: 0xd8f7ff,
            opacity: 0.08,
            envMapIntensity: 0.9,
        });
        esfera.position.copy(C);
        this.scene.add(esfera);
        const borde = new THREE.Mesh(
            new THREE.SphereGeometry(R * 1.005, 64, 48),
            rimMaterial('#7fe9ff', 0.7, 3),
        );
        borde.position.copy(C);
        borde.renderOrder = 6;
        this.scene.add(borde);
        const ecuador = new THREE.Mesh(
            new THREE.TorusGeometry(R + 0.02, 0.05, 12, 128),
            cromo,
        );
        ecuador.rotation.x = Math.PI / 2;
        ecuador.position.copy(C);
        this.scene.add(ecuador);
        const rejilla = new THREE.Mesh(
            new THREE.CylinderGeometry(0.55, 0.55, 0.06, 40),
            cromo,
        );
        rejilla.position.set(0, C.y - R + 0.12, 0);
        this.scene.add(rejilla);
        const altoDelTubo = 1.4;
        const tubo = glassPair(
            new THREE.CylinderGeometry(0.3, 0.3, altoDelTubo, 32, 1, true),
            { opacity: 0.12 },
        );
        tubo.position.set(0, C.y + R - 0.1 + altoDelTubo / 2, 0);
        this.scene.add(tubo);
        this.arribaDelTubo = C.y + R - 0.1 + altoDelTubo;
        this.aroDeNeon(0.33, C.y + R + 0.02, NEON_M);
        this.aroDeNeon(0.33, this.arribaDelTubo, NEON_M);
    }

    /** Bolillas de colores, sin número. */
    private armarBolillas(): void {
        this.bolillas = new THREE.InstancedMesh(
            new THREE.SphereGeometry(r, 24, 16),
            new THREE.MeshPhysicalMaterial({
                roughness: 0.18,
                clearcoat: 1,
                clearcoatRoughness: 0.1,
            }),
            BOLILLAS,
        );
        const color = new THREE.Color();
        for (let i = 0; i < BOLILLAS; i++) {
            this.bolillas.setColorAt(i, color.set(COLORES[i % COLORES.length]));
            this.p.set([azar(-1, 1), C.y - azar(0.6, 1.3), azar(-1, 1)], i * 3);
        }
        this.scene.add(this.bolillas);
    }

    /** El aire levanta las bolillas desde abajo; rebotan en el vidrio y entre sí. */
    private moverBolillas(h: number): void {
        const { p: P, v: V } = this;
        const A = this.aire.level;
        const limite = R - r - 0.02;
        const amortiguacion = 1 - 0.15 * h;
        for (let i = 0; i < BOLILLAS; i++) {
            const k = i * 3;
            V[k + 1] -= 9.8 * h;
            if (A > 0.01 && P[k + 1] < C.y - 0.25 * R) {
                V[k + 1] += A * azar(10, 42) * h;
                V[k] += A * azar(-9, 9) * h;
                V[k + 2] += A * azar(-9, 9) * h;
            }
            V[k] *= amortiguacion;
            V[k + 1] *= amortiguacion;
            V[k + 2] *= amortiguacion;
            P[k] += V[k] * h;
            P[k + 1] += V[k + 1] * h;
            P[k + 2] += V[k + 2] * h;
            const dx = P[k] - C.x;
            const dy = P[k + 1] - C.y;
            const dz = P[k + 2] - C.z;
            const d = Math.hypot(dx, dy, dz);
            if (d <= limite) continue;

            const nx = dx / d;
            const ny = dy / d;
            const nz = dz / d;
            P[k] = C.x + nx * limite;
            P[k + 1] = C.y + ny * limite;
            P[k + 2] = C.z + nz * limite;
            const vn = V[k] * nx + V[k + 1] * ny + V[k + 2] * nz;
            if (vn <= 0) continue;

            V[k] -= 1.8 * vn * nx;
            V[k + 1] -= 1.8 * vn * ny;
            V[k + 2] -= 1.8 * vn * nz;
            if (vn > 2.5 && this.puedeGolpear(35))
                sfx((t) =>
                    noiseHit(t, {
                        freq: azar(4200, 5600),
                        q: 5,
                        vol: Math.min(1, vn / 7) * 0.05,
                        decay: 0.025,
                        dest: this.bus,
                    }),
                );
        }
        const minimo2 = 4 * r * r;
        for (let i = 0; i < BOLILLAS; i++) {
            for (let j = i + 1; j < BOLILLAS; j++) {
                const a = i * 3;
                const b = j * 3;
                const dx = P[b] - P[a];
                const dy = P[b + 1] - P[a + 1];
                const dz = P[b + 2] - P[a + 2];
                const d2 = dx * dx + dy * dy + dz * dz;
                if (d2 >= minimo2 || d2 < 1e-9) continue;

                const d = Math.sqrt(d2);
                const nx = dx / d;
                const ny = dy / d;
                const nz = dz / d;
                const empuje = (2 * r - d) / 2;
                P[a] -= nx * empuje;
                P[a + 1] -= ny * empuje;
                P[a + 2] -= nz * empuje;
                P[b] += nx * empuje;
                P[b + 1] += ny * empuje;
                P[b + 2] += nz * empuje;
                const relativa =
                    (V[b] - V[a]) * nx +
                    (V[b + 1] - V[a + 1]) * ny +
                    (V[b + 2] - V[a + 2]) * nz;
                if (relativa >= 0) continue;

                const impulso = -0.925 * relativa;
                V[a] -= nx * impulso;
                V[a + 1] -= ny * impulso;
                V[a + 2] -= nz * impulso;
                V[b] += nx * impulso;
                V[b + 1] += ny * impulso;
                V[b + 2] += nz * impulso;
            }
        }
    }
}

export default function crearMaquina(): Escena {
    return new Maquina();
}
