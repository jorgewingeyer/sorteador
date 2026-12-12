import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import type { Escena } from '../escena';
import { Escena3D } from '../escena3d';
import { renglonesDelNumero } from '../numeros';
import {
    Sound,
    bell,
    clack,
    fanfare,
    noiseHit,
    pop,
    sfx,
    thunk,
    whoosh,
} from '../sonido';
import {
    DOWN,
    Sparks,
    dummy,
    fadeTex,
    glassPair,
    makePoints,
    metal,
    radialTex,
    softSparkTex,
} from '../tres';
import { makeHeroBall, makePlaque, rodBetween, woodTexture } from './piezas';

type Color = readonly [number, number, number];

const azar = (min: number, max: number) => min + Math.random() * (max - min);

const MADERAS = ['#f3e5c4', '#ead2a0', '#d8b073', '#c9945a', '#f6ecd6'];
const CHISPAS_DORADAS: readonly Color[] = [
    [1, 0.82, 0.45],
    [1, 0.65, 0.3],
    [1, 0.95, 0.75],
];
const BOLILLAS = 24;
/** Radio de cada bolilla y de la jaula, y centro de la jaula. */
const r = 0.18;
const R = 1.3;
const C = new THREE.Vector3(0, 2.75, 0);
const POLVO = 170;

/**
 * Bolillero clásico: una jaula de bronce con bolillas de madera sin número sobre una mesa con
 * paño. La cuenta acelera la manivela; con el resultado cae una sola bolilla por el tubo, sube
 * hacia el público y se abre en un cartel de bronce con el número completo.
 */
class Bolillero extends Escena3D {
    private jaula!: THREE.Group;
    private bolillas!: THREE.InstancedMesh;
    private polvo!: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private recorridoDelTubo: THREE.Vector3[] = [];
    private readonly copa = new THREE.Vector3(0, 0.34, 2.75);
    private readonly p = new Float32Array(BOLILLAS * 3);
    private readonly v = new Float32Array(BOLILLAS * 3);
    /** Velocidad de giro de la jaula, en radianes por segundo. */
    private readonly giro = { w: 0.7 };
    private angulo = 0;
    private trinquete = 0;
    private chispas!: Sparks;
    private cartel: { grupo: THREE.Group; reposo: THREE.Vector3 } | null = null;

    constructor() {
        super({
            fov: 33,
            exposicion: 1.15,
            resplandor: null,
            opaco: false,
            sombras: true,
            entorno: true,
        });
    }

    cuenta(valor: number): void {
        this.sorteando = true;
        if (valor > 0) {
            const k = 3 - valor;
            this.animador.animar(this.giro, {
                w: [1.8, 2.8, 3.8][k],
                duration: 500,
                ease: 'outQuad',
            });
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            sfx((t) =>
                bell([523.25, 659.25, 783.99][k], t, 0.11, 1.1, this.bus),
            );
            return;
        }

        // ¡YA!: la manivela gira a toda velocidad
        this.animador.animar(this.giro, {
            w: 6,
            duration: 400,
            ease: 'outQuad',
        });
        sfx((t) => {
            whoosh(t, 0.8, 200, 2500, 0.1);
            bell(1046.5, t, 0.12, 1.4);
        });
    }

    async revelar(carton: string): Promise<void> {
        Sound.fade(this.bus, 200);
        await this.tipografiaLista();
        if (!this.renderer) return;

        const renglones = renglonesDelNumero(carton, 3);
        const distancia = 5.4;
        const vista = this.tamanoVisible(distancia);
        const destino = this.puntoEnPantalla(0, 0, distancia);
        const cartel = makePlaque(renglones);
        const ancho =
            renglones.length > 1 ? 0.8 : renglones[0].length > 5 ? 0.66 : 0.54;
        const escalaCartel = Math.min(
            (ancho * vista.w) / cartel.w,
            ((renglones.length > 1 ? 0.42 : 0.36) * vista.h) / cartel.h,
        );
        const tamanoBolilla = 0.3 * vista.h;
        const S = tamanoBolilla / (2 * r);
        const bolilla = makeHeroBall(r);
        const g = bolilla.group;
        const salida = new THREE.Vector3(0, C.y - R + r + 0.08, 0);
        g.position.copy(salida);
        this.scene.add(g);

        // Se frena la jaula y cae una sola bolilla por el tubo
        this.animador.animar(this.giro, {
            w: 0,
            duration: 700,
            ease: 'outCubic',
        });
        await this.animador.esperar(200);
        if (!this.renderer) return;
        const camino = new THREE.CatmullRomCurve3([
            salida,
            new THREE.Vector3(0, C.y - R - 0.08, 0),
            ...this.recorridoDelTubo,
            this.copa,
        ]);
        const caida = { u: 0 };
        const anterior = g.position.clone();
        let rodado = 0;
        sfx((t) => {
            thunk(t + 0.1, 0.25);
            whoosh(t + 0.2, 1.0, 120, 320, 0.06);
        });
        await this.animador.jugar(caida, {
            u: 1,
            duration: 950,
            ease: 'inQuad',
            onUpdate: () => {
                camino.getPointAt(caida.u, g.position);
                rodado += g.position.distanceTo(anterior) / r;
                anterior.copy(g.position);
                g.rotation.set(rodado, 0, 0);
            },
        });
        if (!this.renderer) return;
        sfx((t) => {
            thunk(t);
            bell(1046.5, t + 0.04, 0.13, 1.4);
        });

        // Sube hacia la cámara
        const desde = g.position.clone();
        const q0 = g.quaternion.clone();
        const q1 = this.camera.quaternion.clone();
        const subida = { k: 0 };
        sfx((t) => whoosh(t, 0.8, 300, 2200, 0.1));
        await this.animador.jugar(subida, {
            k: 1,
            duration: 750,
            ease: 'inOutCubic',
            onUpdate: () => {
                g.position.lerpVectors(desde, destino, subida.k);
                g.position.y += Math.sin(subida.k * Math.PI) * 0.6;
                g.scale.setScalar(1 + (S - 1) * subida.k);
                g.quaternion.slerpQuaternions(q0, q1, subida.k);
            },
        });
        if (!this.renderer) return;

        // Se abre y despliega el cartel con el número
        const grupo = cartel.group;
        grupo.position
            .copy(destino)
            .add(new THREE.Vector3(0, 0, 0.12).applyQuaternion(q1));
        grupo.quaternion.copy(q1);
        grupo.scale.set(escalaCartel * 0.04, escalaCartel * 0.3, escalaCartel);
        this.scene.add(grupo);
        const separacion =
            (cartel.h * escalaCartel * 0.5 + tamanoBolilla * 0.35) / S;
        sfx((t) => {
            pop(t);
            fanfare(t + 0.1, 523.25);
        });
        this.animador.animar(bolilla.top.position, {
            y: separacion,
            duration: 550,
            ease: 'outCubic',
        });
        this.animador.animar(bolilla.bottom.position, {
            y: -separacion,
            duration: 550,
            ease: 'outCubic',
        });
        bolilla.materials.forEach((material) =>
            this.animador.animar(material, {
                opacity: 0,
                duration: 450,
                delay: 120,
            }),
        );
        this.chispas.emit(destino, 180, {
            speed: 3,
            life: [0.9, 1.7],
            colors: CHISPAS_DORADAS,
            lift: 1,
        });
        await this.animador.jugar(grupo.scale, {
            x: escalaCartel,
            y: escalaCartel,
            duration: 600,
            ease: 'outBack(1.2)',
        });
        g.visible = false;
        this.cartel = { grupo, reposo: grupo.position.clone() };
        this.sorteando = false;
        await this.animador.esperar(150);
    }

    protected armar(): void {
        const scene = this.scene;
        Object.assign(this.cam, { y: 3.3, z: 13.2, ly: 2.5 });
        scene.add(new THREE.HemisphereLight(0xffe2b8, 0x1a0c04, 0.45));
        const principal = new THREE.SpotLight(0xffd9a0, 4.2, 0, 0.42, 0.75, 0);
        principal.position.set(0.6, 11.5, 3.5);
        principal.target.position.set(0, 1.6, 0.4);
        principal.castShadow = true;
        principal.shadow.mapSize.set(1024, 1024);
        principal.shadow.bias = -0.0004;
        scene.add(principal, principal.target);
        const relleno = new THREE.DirectionalLight(0xffc27a, 0.5);
        relleno.position.set(-6, 4, 8);
        scene.add(relleno);
        const contraluz = new THREE.DirectionalLight(0xffa64d, 1.3);
        contraluz.position.set(4, 5, -7);
        scene.add(contraluz);

        // Haz del foco y polvo flotando en la luz
        const formaHaz = new THREE.ConeGeometry(3.4, 12, 40, 1, true);
        formaHaz.translate(0, -6, 0);
        const haz = new THREE.Mesh(
            formaHaz,
            new THREE.MeshBasicMaterial({
                color: '#ffcf8a',
                map: fadeTex(),
                transparent: true,
                opacity: 0.08,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
                side: THREE.DoubleSide,
            }),
        );
        haz.position.copy(principal.position);
        haz.quaternion.setFromUnitVectors(
            DOWN,
            principal.target.position
                .clone()
                .sub(principal.position)
                .normalize(),
        );
        scene.add(haz);
        this.polvo = makePoints(
            POLVO,
            new THREE.PointsMaterial({
                map: radialTex(),
                size: 0.05,
                color: 0xffe1b0,
                transparent: true,
                opacity: 0.7,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            }),
            (_, v) => v.set(azar(-2.6, 2.6), azar(0.4, 8), azar(-1, 3)),
        );
        scene.add(this.polvo);

        this.armarMesa();
        const bronce = metal(0xd9a54a, 0.3);
        const maderaOscura = new THREE.MeshStandardMaterial({
            map: woodTexture('#3b200d'),
            roughness: 0.5,
        });
        this.armarSoportes(bronce, maderaOscura);
        this.armarJaula(bronce, maderaOscura);
        this.armarTubo(bronce);
        this.armarBolillas();

        this.chispas = new Sparks(200, softSparkTex(), 0.14);
        scene.add(this.chispas.points);
    }

    protected actualizar(dt: number, t: number): void {
        this.angulo += this.giro.w * dt;
        this.jaula.rotation.x = this.angulo;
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

        // Trinquete de la manivela
        this.trinquete += this.giro.w * dt;
        if (this.trinquete > 0.55) {
            this.trinquete = 0;
            if (this.sorteando && this.giro.w > 0.4)
                sfx((at) =>
                    noiseHit(at, {
                        freq: 2600,
                        q: 9,
                        vol: 0.035,
                        decay: 0.02,
                        dest: this.bus,
                    }),
                );
        }
        const polvo = this.polvo.geometry.attributes.position
            .array as Float32Array;
        for (let i = 0; i < polvo.length; i += 3) {
            polvo[i + 1] += Math.sin(t * 0.3 + i) * 0.002;
            polvo[i] += Math.cos(t * 0.2 + i) * 0.0015;
        }
        this.polvo.geometry.attributes.position.needsUpdate = true;
        if (this.cartel)
            this.cartel.grupo.position.y =
                this.cartel.reposo.y + Math.sin(t * 1.3) * 0.025;
        this.chispas.update(dt, 2.4);
    }

    /** Modo liviano: sin el polvo del haz. */
    protected aliviarEscena(): void {
        this.polvo.visible = false;
    }

    /** Mesa de madera con paño bordó. */
    private armarMesa(): void {
        const mesa = new THREE.Mesh(
            new RoundedBoxGeometry(9, 0.3, 5.2, 3, 0.05),
            new THREE.MeshStandardMaterial({
                map: woodTexture('#5a3418'),
                roughness: 0.45,
                metalness: 0.05,
            }),
        );
        mesa.position.set(0, -0.15, 0.6);
        mesa.receiveShadow = true;
        this.scene.add(mesa);
        const pano = new THREE.Mesh(
            new THREE.BoxGeometry(4.6, 0.02, 3.8),
            new THREE.MeshStandardMaterial({
                color: 0x5a1020,
                roughness: 0.95,
            }),
        );
        pano.position.set(0, 0.01, 0.7);
        pano.receiveShadow = true;
        this.scene.add(pano);
    }

    /** Base de madera y soportes de bronce. */
    private armarSoportes(
        bronce: THREE.Material,
        maderaOscura: THREE.Material,
    ): void {
        const base = new THREE.Mesh(
            new RoundedBoxGeometry(3.6, 0.36, 1.9, 3, 0.05),
            maderaOscura,
        );
        base.position.y = 0.18;
        base.castShadow = base.receiveShadow = true;
        this.scene.add(base);
        for (const s of [-1, 1]) {
            const borde = new THREE.Mesh(
                new THREE.BoxGeometry(3.62, 0.04, 0.04),
                bronce,
            );
            borde.position.set(0, 0.36, s * 0.95);
            this.scene.add(borde);
        }
        for (const sx of [-1, 1]) {
            for (const sz of [-1, 1])
                this.scene.add(
                    rodBetween(
                        new THREE.Vector3(sx * 1.62, 0.36, sz * 0.72),
                        new THREE.Vector3(sx * 1.62, C.y, 0),
                        0.05,
                        bronce,
                    ),
                );
            const eje = new THREE.Mesh(
                new THREE.CylinderGeometry(0.13, 0.13, 0.16, 24),
                bronce,
            );
            eje.rotation.z = Math.PI / 2;
            eje.position.set(sx * 1.62, C.y, 0);
            this.scene.add(eje);
        }
    }

    /** La jaula esférica, que gira sobre el eje x, con su manivela. */
    private armarJaula(
        bronce: THREE.Material,
        maderaOscura: THREE.Material,
    ): void {
        this.jaula = new THREE.Group();
        this.jaula.position.copy(C);
        this.scene.add(this.jaula);
        const alambre = metal(0xe0b45c, 0.32);
        for (let i = 0; i < 10; i++) {
            const aro = new THREE.Mesh(
                new THREE.TorusGeometry(R, 0.018, 6, 96),
                alambre,
            );
            aro.rotation.x = (i * Math.PI) / 10;
            aro.castShadow = true;
            this.jaula.add(aro);
        }
        for (const f of [-0.92, -0.6, -0.3, 0, 0.3, 0.6, 0.92]) {
            const x = f * R;
            const aro = new THREE.Mesh(
                new THREE.TorusGeometry(Math.sqrt(R * R - x * x), 0.02, 6, 72),
                alambre,
            );
            aro.rotation.y = Math.PI / 2;
            aro.position.x = x;
            this.jaula.add(aro);
        }
        for (const s of [-1, 1]) {
            const tapa = new THREE.Mesh(
                new THREE.CylinderGeometry(0.2, 0.2, 0.1, 24),
                bronce,
            );
            tapa.rotation.z = Math.PI / 2;
            tapa.position.x = s * (R + 0.02);
            this.jaula.add(tapa);
        }
        this.jaula.add(
            rodBetween(
                new THREE.Vector3(-1.75, 0, 0),
                new THREE.Vector3(1.95, 0, 0),
                0.05,
                bronce,
            ),
        );
        this.jaula.add(
            rodBetween(
                new THREE.Vector3(1.9, 0, 0),
                new THREE.Vector3(1.9, 0.75, 0),
                0.045,
                bronce,
            ),
        );
        const perilla = new THREE.Mesh(
            new THREE.CylinderGeometry(0.07, 0.07, 0.34, 16),
            maderaOscura,
        );
        perilla.rotation.z = Math.PI / 2;
        perilla.position.set(2.08, 0.75, 0);
        this.jaula.add(perilla);
    }

    /** Embudo y tubo de vidrio hasta la copa del frente. */
    private armarTubo(bronce: THREE.Material): void {
        const embudo = new THREE.Mesh(
            new THREE.CylinderGeometry(0.45, 0.22, 0.32, 32, 1, true),
            new THREE.MeshStandardMaterial({
                color: 0xd9a54a,
                metalness: 1,
                roughness: 0.3,
                side: THREE.DoubleSide,
            }),
        );
        embudo.position.set(0, C.y - R - 0.22, 0);
        this.scene.add(embudo);
        this.recorridoDelTubo = [
            new THREE.Vector3(0, 1.05, 0),
            new THREE.Vector3(0, 0.78, 0.45),
            new THREE.Vector3(0.18, 0.62, 1.2),
            new THREE.Vector3(0, 0.5, 1.9),
            new THREE.Vector3(0, 0.42, 2.45),
        ];
        this.scene.add(
            glassPair(
                new THREE.TubeGeometry(
                    new THREE.CatmullRomCurve3(this.recorridoDelTubo),
                    80,
                    0.24,
                    20,
                    false,
                ),
                { color: 0xfff4e0, opacity: 0.16 },
            ),
        );
        const copa = new THREE.Mesh(
            new THREE.CylinderGeometry(0.22, 0.27, 0.2, 32),
            bronce,
        );
        copa.position.set(0, 0.1, 2.75);
        copa.castShadow = true;
        this.scene.add(copa);
    }

    /** Bolillas de madera sin número. */
    private armarBolillas(): void {
        this.bolillas = new THREE.InstancedMesh(
            new THREE.SphereGeometry(r, 28, 20),
            new THREE.MeshPhysicalMaterial({
                roughness: 0.32,
                clearcoat: 0.7,
                clearcoatRoughness: 0.25,
            }),
            BOLILLAS,
        );
        this.bolillas.castShadow = true;
        const color = new THREE.Color();
        for (let i = 0; i < BOLILLAS; i++) {
            this.bolillas.setColorAt(i, color.set(MADERAS[i % MADERAS.length]));
            this.p.set(
                [
                    C.x + azar(-0.8, 0.8),
                    C.y - azar(0.2, 0.9),
                    C.z + azar(-0.6, 0.6),
                ],
                i * 3,
            );
        }
        this.scene.add(this.bolillas);
    }

    /** Las bolillas caen, la jaula las arrastra al girar y chocan entre sí. */
    private moverBolillas(h: number): void {
        const { p: P, v: V } = this;
        const limite = R - r - 0.03;
        const w = this.giro.w;
        for (let i = 0; i < BOLILLAS; i++) {
            const k = i * 3;
            V[k + 1] -= 9.8 * h;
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
            // La jaula arrastra a la bolilla: velocidad de la pared = giro × radio
            const wy = -w * nz * limite;
            const wz = w * ny * limite;
            let rx = V[k];
            let ry = V[k + 1] - wy;
            let rz = V[k + 2] - wz;
            const vn = rx * nx + ry * ny + rz * nz;
            if (vn > 0) {
                rx -= 1.35 * vn * nx;
                ry -= 1.35 * vn * ny;
                rz -= 1.35 * vn * nz;
                if (vn > 2.2 && this.puedeGolpear())
                    sfx((t) =>
                        noiseHit(t, {
                            freq: azar(3000, 4200),
                            q: 8,
                            vol: Math.min(1, vn / 6) * 0.05,
                            decay: 0.03,
                            dest: this.bus,
                        }),
                    );
            }
            const vn2 = rx * nx + ry * ny + rz * nz;
            const f = 0.22;
            V[k] = rx - (rx - vn2 * nx) * f;
            V[k + 1] = ry - (ry - vn2 * ny) * f + wy;
            V[k + 2] = rz - (rz - vn2 * nz) * f + wz;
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

                const impulso = -0.75 * relativa;
                V[a] -= nx * impulso;
                V[a + 1] -= ny * impulso;
                V[a + 2] -= nz * impulso;
                V[b] += nx * impulso;
                V[b + 1] += ny * impulso;
                V[b + 2] += nz * impulso;
                if (-relativa > 1.6 && this.puedeGolpear())
                    sfx((t) =>
                        clack(t, Math.min(1, -relativa / 5) * 0.1, this.bus),
                    );
            }
        }
    }
}

export default function crearBolillero(): Escena {
    return new Bolillero();
}
