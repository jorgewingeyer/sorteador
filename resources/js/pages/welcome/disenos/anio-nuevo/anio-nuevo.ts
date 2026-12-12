import * as THREE from 'three';
import type { Escena } from '../escena';
import { Escena3D } from '../escena3d';
import { renglonesDelNumero } from '../numeros';
import {
    Sound,
    bell,
    boom,
    crackle,
    dong,
    fanfare,
    sfx,
    tick,
    whistle,
} from '../sonido';
import {
    canvasTex,
    gradientTex,
    layoutText,
    makePoints,
    radialTex,
    textureFromCanvas,
} from '../tres';
import { brilloDeChispa } from './chispas';

type Color = readonly [number, number, number];

const azar = (min: number, max: number) => min + Math.random() * (max - min);
const elegir = <T>(lista: readonly T[]): T =>
    lista[Math.floor(Math.random() * lista.length)];
const limitar = (v: number, a: number, b: number) =>
    Math.min(b, Math.max(a, v));
const suave = (k: number) =>
    k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;

const COLORES_FUEGO: readonly Color[] = [
    [1, 0.78, 0.3],
    [1, 0.3, 0.35],
    [0.35, 1, 0.55],
    [0.35, 0.6, 1],
    [1, 0.4, 1],
    [1, 1, 1],
    [0.3, 1, 1],
];
const DORADO: Color = [1, 0.8, 0.42];
const ROMANOS = [
    'XII',
    'I',
    'II',
    'III',
    'IIII',
    'V',
    'VI',
    'VII',
    'VIII',
    'IX',
    'X',
    'XI',
];
/** Partículas de los fuegos (cohetes, chispas y estelas) en un solo sistema. */
const MAXIMO = 7000;
const ESTRELLAS = 700;
const CHISPA = 0;
const COHETE = 1;
const ESTELA = 2;

function dibujarEsfera(ctx: CanvasRenderingContext2D, w: number): void {
    const c = w / 2;
    const fondo = ctx.createRadialGradient(c, c, 10, c, c, c);
    fondo.addColorStop(0, '#fff8e6');
    fondo.addColorStop(0.8, '#f6e2b8');
    fondo.addColorStop(1, '#d9b46a');
    ctx.fillStyle = fondo;
    ctx.beginPath();
    ctx.arc(c, c, c, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = '#3b2a10';
    for (let i = 0; i < 60; i++) {
        const a = (i / 60) * Math.PI * 2;
        const grande = i % 5 === 0;
        const r0 = c * (grande ? 0.8 : 0.87);
        const r1 = c * 0.92;
        ctx.lineWidth = grande ? 9 : 3;
        ctx.beginPath();
        ctx.moveTo(c + Math.sin(a) * r0, c - Math.cos(a) * r0);
        ctx.lineTo(c + Math.sin(a) * r1, c - Math.cos(a) * r1);
        ctx.stroke();
    }
    ctx.fillStyle = '#2a1d0a';
    ctx.font = '700 44px "Playfair Display", serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ROMANOS.forEach((numero, i) => {
        const a = (i / 12) * Math.PI * 2;
        ctx.fillText(
            numero,
            c + Math.sin(a) * c * 0.64,
            c - Math.cos(a) * c * 0.64,
        );
    });
}

function texturaDeVentanas(): THREE.CanvasTexture {
    const textura = canvasTex(64, 128, (ctx, w, h) => {
        ctx.fillStyle = '#000';
        ctx.fillRect(0, 0, w, h);
        const encendidas = ['#ffd27a', '#ffe7b0', '#ffc061', '#cfe0ff'];
        for (let y = 6; y < h - 6; y += 12) {
            for (let x = 6; x < w - 6; x += 14) {
                if (Math.random() < 0.42) {
                    ctx.globalAlpha = azar(0.5, 1);
                    ctx.fillStyle = elegir(encendidas);
                    ctx.fillRect(x, y, 7, 7);
                }
            }
        }
        ctx.globalAlpha = 1;
    });
    textura.wrapS = textura.wrapT = THREE.RepeatWrapping;

    return textura;
}

interface Manecilla {
    pivote: THREE.Group;
}

/** Chispas que vuelan desde el estallido hasta formar el número. */
interface TextoDeChispas {
    points: THREE.Points;
    pos: Float32Array;
    col: Float32Array;
    destinos: Float32Array;
    direcciones: Float32Array;
    demoras: Float32Array;
    n: number;
    centro: [number, number, number];
    radio: number;
    inicio: number;
    duracion: number;
    atenuacion: { v: number };
}

/**
 * Año Nuevo: una ciudad de noche con la torre del reloj. La cuenta mueve el segundero a 57, 58 y
 * 59; en el ¡YA! dan las doce y empiezan los fuegos. Con el resultado sube un cohete dorado y sus
 * chispas escriben el número.
 */
class AnioNuevo extends Escena3D {
    private texturaPunto!: THREE.Texture;
    private estrellas!: THREE.Points<
        THREE.BufferGeometry,
        THREE.PointsMaterial
    >;
    private faseEstrellas!: Float32Array;
    private faro!: THREE.Mesh<THREE.SphereGeometry, THREE.MeshBasicMaterial>;
    private materialEsfera!: THREE.MeshBasicMaterial;
    private readonly brilloEsfera = { v: 0.85 };
    private horaria!: Manecilla;
    private minutero!: Manecilla;
    private segundero!: Manecilla;
    private readonly reloj = { s: 0, m: 59, contando: false };

    private readonly pos = new Float32Array(MAXIMO * 3);
    private readonly col = new Float32Array(MAXIMO * 3);
    private readonly vel = new Float32Array(MAXIMO * 3);
    private readonly base = new Float32Array(MAXIMO * 3);
    private readonly vida = new Float32Array(MAXIMO);
    private readonly vidaMaxima = new Float32Array(MAXIMO);
    private readonly tipo = new Uint8Array(MAXIMO);
    private readonly freno = new Float32Array(MAXIMO);
    private readonly gravedad = new Float32Array(MAXIMO);
    private readonly colorDelCohete = new Uint8Array(MAXIMO);
    /** Partículas en uso: en modo liviano, la mitad. */
    private limite = MAXIMO;
    private siguiente = 0;
    private fuegos!: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private ritmoDeFuegos = 0;
    private acumulado = 0;
    private cohete: THREE.Sprite | null = null;
    private texto: TextoDeChispas | null = null;

    constructor() {
        super({
            fov: 40,
            exposicion: 1,
            resplandor: [0.7, 0.45, 0.9],
            opaco: true,
            sombras: false,
            entorno: false,
        });
    }

    cuenta(valor: number): void {
        this.sorteando = true;
        if (valor > 0) {
            const k = 3 - valor;
            this.reloj.contando = true;
            this.animador.animar(this.reloj, {
                s: 57 + k,
                duration: 180,
                ease: 'outBack(2.5)',
            });
            this.animador.animar(this.brilloEsfera, {
                v: 0.85 + k * 0.03,
                duration: 300,
            });
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            sfx((t) => {
                tick(t, k % 2 === 0, this.bus);
                bell([392, 440, 493.88][k], t + 0.03, 0.1, 1.2, this.bus);
            });
            return;
        }

        // ¡YA!: dan las doce y empiezan los fuegos
        this.reloj.contando = true;
        this.animador.animar(this.reloj, {
            s: 60,
            m: 60,
            duration: 220,
            ease: 'outBack(2)',
        });
        this.animador.animar(this.brilloEsfera, {
            v: [
                { to: 1.8, duration: 120 },
                { to: 0.9, duration: 900 },
            ],
        });
        sfx((t) => {
            dong(t, 0.32);
            whistle(t + 0.2, 0.8, 0.05);
        });
        this.ritmoDeFuegos = 2.6;
        this.lanzarCohete();
        for (let j = 1; j < 5; j++)
            void this.animador.esperar(j * 150).then(() => {
                if (this.renderer) this.lanzarCohete();
            });
    }

    async revelar(carton: string): Promise<void> {
        Sound.fade(this.bus, 200);
        await this.tipografiaLista();
        if (!this.renderer) return;

        const renglones = renglonesDelNumero(carton, 3);
        const distancia = 9;
        const vista = this.tamanoVisible(distancia);
        const destino = this.puntoEnPantalla(0, 0.1, distancia);
        const guia = this.puntosDelTexto(renglones, vista, destino);
        this.ritmoDeFuegos = 0.6;

        // Sube un cohete dorado
        const cohete = new THREE.Sprite(
            new THREE.SpriteMaterial({
                map: this.texturaPunto,
                color: new THREE.Color(3, 2.3, 1.2),
                transparent: true,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        cohete.scale.setScalar(0.5);
        const salida = new THREE.Vector3(0, 1, -5);
        cohete.position.copy(salida);
        this.scene.add(cohete);
        this.cohete = cohete;
        sfx((t) => whistle(t, 0.75, 0.08));
        const vuelo = { k: 0 };
        await this.animador.jugar(vuelo, {
            k: 1,
            duration: 700,
            ease: 'outQuad',
            onUpdate: () => {
                cohete.position.lerpVectors(salida, destino, vuelo.k);
                cohete.position.x += Math.sin(vuelo.k * 9) * 0.08;
            },
        });
        this.cohete = null;
        this.scene.remove(cohete);
        cohete.material.dispose();
        if (!this.renderer) return;

        // Estalla: destello y chispas que escriben el número
        sfx((t) => {
            boom(t, 0.6);
            crackle(t + 0.3, 30, 0.07);
            fanfare(t + 0.5, 587.33, 0.11);
        });
        const destello = new THREE.Sprite(
            new THREE.SpriteMaterial({
                map: this.texturaPunto,
                color: new THREE.Color(1.6, 1.35, 0.9),
                transparent: true,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        destello.position.copy(destino);
        destello.scale.setScalar(0.5);
        this.scene.add(destello);
        this.animador.animar(destello.scale, {
            x: vista.w * 0.45,
            y: vista.w * 0.45,
            duration: 400,
            ease: 'outQuad',
        });
        this.animador.animar(destello.material, {
            opacity: 0,
            duration: 500,
            ease: 'inQuad',
            onComplete: () => {
                this.scene.remove(destello);
                destello.material.dispose();
            },
        });

        this.armarTextoDeChispas(guia, destino, vista);

        // Texto nítido sobre una placa oscura suave, para que se lea bien
        const texturaPlaca = canvasTex(256, 128, (ctx, w, h) => {
            const sombra = ctx.createRadialGradient(
                w / 2,
                h / 2,
                0,
                w / 2,
                h / 2,
                w / 2,
            );
            sombra.addColorStop(0, 'rgba(2,3,12,.85)');
            sombra.addColorStop(0.6, 'rgba(2,3,12,.55)');
            sombra.addColorStop(1, 'rgba(2,3,12,0)');
            ctx.fillStyle = sombra;
            ctx.fillRect(0, 0, w, h);
        });
        const materialPlaca = new THREE.MeshBasicMaterial({
            map: texturaPlaca,
            transparent: true,
            opacity: 0,
            depthWrite: false,
        });
        const placa = new THREE.Mesh(
            new THREE.PlaneGeometry(guia.ancho * 1.3, guia.alto * 1.7),
            materialPlaca,
        );
        placa.position
            .copy(destino)
            .addScaledVector(
                new THREE.Vector3(0, 0, -1).applyQuaternion(
                    this.camera.quaternion,
                ),
                0.05,
            );
        placa.quaternion.copy(this.camera.quaternion);
        placa.renderOrder = -1;
        this.scene.add(placa);
        const materialTexto = new THREE.MeshBasicMaterial({
            map: textureFromCanvas(guia.nitido),
            transparent: true,
            opacity: 0,
            depthWrite: false,
        });
        const texto = new THREE.Mesh(
            new THREE.PlaneGeometry(guia.ancho, guia.alto),
            materialTexto,
        );
        texto.position.copy(destino);
        texto.quaternion.copy(this.camera.quaternion);
        texto.renderOrder = 10;
        this.scene.add(texto);
        this.animador.animar(materialPlaca, { opacity: 1, duration: 700 });

        await this.animador.esperar(1450);
        if (this.texto)
            this.animador.animar(this.texto.atenuacion, {
                v: 0.3,
                duration: 600,
            });
        await this.animador.jugar(materialTexto, {
            opacity: 1,
            duration: 380,
        });
        this.sorteando = false;
        await this.animador.esperar(120);
    }

    protected armar(): void {
        const scene = this.scene;
        scene.background = gradientTex([
            [0, '#01020a'],
            [0.5, '#071030'],
            [0.82, '#1d1540'],
            [1, '#3a2048'],
        ]);
        Object.assign(this.cam, { y: 3.2, z: 17, ly: 6.4 });
        scene.add(new THREE.HemisphereLight(0x6f7fbf, 0x0a0a14, 0.6));
        const luna = new THREE.DirectionalLight(0xbcc8ff, 0.6);
        luna.position.set(-5, 10, 6);
        scene.add(luna);
        this.texturaPunto = radialTex();

        // Cielo estrellado
        this.estrellas = makePoints(
            ESTRELLAS,
            new THREE.PointsMaterial({
                map: this.texturaPunto,
                size: 0.35,
                vertexColors: true,
                transparent: true,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            }),
            (_, v) => v.set(azar(-70, 70), azar(4, 45), azar(-70, -50)),
        );
        this.faseEstrellas = Float32Array.from({ length: ESTRELLAS }, () =>
            azar(0, 6.28),
        );
        scene.add(this.estrellas);
        const suelo = new THREE.Mesh(
            new THREE.PlaneGeometry(200, 200),
            new THREE.MeshStandardMaterial({ color: 0x04050b, roughness: 1 }),
        );
        suelo.rotation.x = -Math.PI / 2;
        scene.add(suelo);

        this.armarCiudad();
        this.armarTorre();
        this.armarFuegos();
    }

    protected actualizar(dt: number, t: number): void {
        // Reloj: antes de la cuenta el segundero anda solo
        if (!this.reloj.contando) this.reloj.s = Math.floor(t) % 57;
        this.segundero.pivote.rotation.z = -(this.reloj.s / 60) * Math.PI * 2;
        this.minutero.pivote.rotation.z = -(this.reloj.m / 60) * Math.PI * 2;
        this.horaria.pivote.rotation.z =
            -((11 + this.reloj.m / 60) / 12) * Math.PI * 2;
        this.materialEsfera.color.setScalar(this.brilloEsfera.v);
        this.faro.material.color
            .setRGB(2.5, 1.9, 0.9)
            .multiplyScalar(0.7 + 0.3 * Math.sin(t * 3));

        const colores = this.estrellas.geometry.attributes.color
            .array as Float32Array;
        for (let i = 0; i < ESTRELLAS; i++) {
            const b = 0.5 + 0.5 * Math.sin(t * 1.7 + this.faseEstrellas[i]);
            colores[i * 3] = colores[i * 3 + 1] = 0.55 + b * 0.45;
            colores[i * 3 + 2] = 0.75 + b * 0.25;
        }
        this.estrellas.geometry.attributes.color.needsUpdate = true;

        this.acumulado += dt * this.ritmoDeFuegos;
        while (this.acumulado >= 1) {
            this.acumulado -= 1;
            this.lanzarCohete();
        }
        this.actualizarParticulas(dt, t);
        if (this.cohete)
            this.nacer(
                this.cohete.position.x,
                this.cohete.position.y,
                this.cohete.position.z,
                azar(-0.3, 0.3),
                azar(-0.8, -0.2),
                azar(-0.3, 0.3),
                0.5,
                [1, 0.75, 0.35],
                ESTELA,
                2,
                1,
            );
    }

    /** Modo liviano: la mitad de las chispas y de las estrellas. */
    protected aliviarEscena(): void {
        this.limite = MAXIMO / 2;
        this.siguiente %= this.limite;
        this.vida.fill(0, this.limite);
        this.fuegos.geometry.setDrawRange(0, this.limite);
        this.estrellas.geometry.setDrawRange(0, ESTRELLAS / 2);
    }

    private armarCiudad(): void {
        const ventanas = texturaDeVentanas();
        const cuerpo = new THREE.BoxGeometry(1, 1, 1);
        for (let i = 0; i < 56; i++) {
            const atras = i >= 30;
            let x = azar(-30, 30);
            if (!atras && Math.abs(x) < 2.6) x += x < 0 ? -2.6 : 2.6;
            const w = azar(1.4, 3.2);
            const h = atras ? azar(5, 13) : azar(2.2, 8);
            const d = azar(1.6, 3);
            const textura = ventanas.clone();
            textura.repeat.set(
                Math.max(1, Math.round(w / 1.1)),
                Math.max(1, Math.round(h / 1.6)),
            );
            textura.needsUpdate = true;
            const edificio = new THREE.Mesh(
                cuerpo,
                new THREE.MeshStandardMaterial({
                    color: atras ? 0x0a0d1c : 0x0e1226,
                    roughness: 0.9,
                    emissive: 0xffffff,
                    emissiveMap: textura,
                    emissiveIntensity: atras ? 0.45 : 0.85,
                }),
            );
            edificio.scale.set(w, h, d);
            edificio.position.set(
                x,
                h / 2,
                atras ? azar(-17, -14) : azar(-12, -9.5),
            );
            this.scene.add(edificio);
        }
        ventanas.dispose();
    }

    private armarTorre(): void {
        const scene = this.scene;
        const piedra = new THREE.MeshStandardMaterial({
            color: 0x151a35,
            roughness: 0.75,
        });
        const CY = 7.45;
        const torre = new THREE.Mesh(
            new THREE.BoxGeometry(2.4, 6, 2.4),
            piedra,
        );
        torre.position.set(0, 3, -8);
        scene.add(torre);
        const cabeza = new THREE.Mesh(
            new THREE.BoxGeometry(2.9, 2.9, 2.9),
            new THREE.MeshStandardMaterial({ color: 0x1b2142, roughness: 0.7 }),
        );
        cabeza.position.set(0, CY, -8);
        scene.add(cabeza);
        const techo = new THREE.Mesh(
            new THREE.ConeGeometry(2.3, 3.2, 4),
            new THREE.MeshStandardMaterial({ color: 0x10142b, roughness: 0.8 }),
        );
        techo.rotation.y = Math.PI / 4;
        techo.position.set(0, CY + 3.05, -8);
        scene.add(techo);
        this.faro = new THREE.Mesh(
            new THREE.SphereGeometry(0.16, 16, 12),
            new THREE.MeshBasicMaterial({
                color: new THREE.Color(2.5, 1.9, 0.9),
            }),
        );
        this.faro.position.set(0, CY + 4.8, -8);
        scene.add(this.faro);

        const caraZ = -8 + 1.46;
        const lienzo = document.createElement('canvas');
        lienzo.width = lienzo.height = 512;
        dibujarEsfera(lienzo.getContext('2d') as CanvasRenderingContext2D, 512);
        const textura = textureFromCanvas(lienzo);
        // Los números romanos se redibujan cuando carga su tipografía
        void document.fonts
            ?.load('700 44px "Playfair Display"')
            .then(() => {
                if (!this.renderer) return;
                dibujarEsfera(
                    lienzo.getContext('2d') as CanvasRenderingContext2D,
                    512,
                );
                textura.needsUpdate = true;
            })
            .catch(() => {});
        this.materialEsfera = new THREE.MeshBasicMaterial({ map: textura });
        const esfera = new THREE.Mesh(
            new THREE.CircleGeometry(1.15, 64),
            this.materialEsfera,
        );
        esfera.position.set(0, CY, caraZ);
        scene.add(esfera);
        const aro = new THREE.Mesh(
            new THREE.TorusGeometry(1.17, 0.08, 12, 64),
            new THREE.MeshStandardMaterial({
                color: 0xf3c24f,
                metalness: 0.3,
                roughness: 0.4,
                emissive: 0x6b4a10,
            }),
        );
        aro.position.set(0, CY, caraZ);
        scene.add(aro);

        const manecilla = (
            ancho: number,
            largo: number,
            atras: number,
            color: number,
            z: number,
        ): Manecilla => {
            const geometria = new THREE.BoxGeometry(ancho, largo, 0.03);
            geometria.translate(0, largo / 2 - atras, 0);
            const pivote = new THREE.Group();
            pivote.add(
                new THREE.Mesh(
                    geometria,
                    new THREE.MeshBasicMaterial({ color }),
                ),
            );
            pivote.position.set(0, CY, caraZ + z);
            scene.add(pivote);

            return { pivote };
        };
        this.horaria = manecilla(0.11, 0.62, 0.1, 0x1a1430, 0.03);
        this.minutero = manecilla(0.075, 0.94, 0.12, 0x1a1430, 0.05);
        this.segundero = manecilla(0.03, 1.02, 0.2, 0xc81e3c, 0.07);
    }

    private armarFuegos(): void {
        const geometria = new THREE.BufferGeometry();
        geometria.setAttribute(
            'position',
            new THREE.BufferAttribute(this.pos, 3).setUsage(
                THREE.DynamicDrawUsage,
            ),
        );
        geometria.setAttribute(
            'color',
            new THREE.BufferAttribute(this.col, 3).setUsage(
                THREE.DynamicDrawUsage,
            ),
        );
        this.fuegos = new THREE.Points(
            geometria,
            new THREE.PointsMaterial({
                map: this.texturaPunto,
                size: 0.2,
                vertexColors: true,
                transparent: true,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            }),
        );
        this.fuegos.frustumCulled = false;
        this.scene.add(this.fuegos);
    }

    private nacer(
        x: number,
        y: number,
        z: number,
        vx: number,
        vy: number,
        vz: number,
        vida: number,
        color: Color,
        tipo = CHISPA,
        freno = 1.15,
        gravedad = 2,
    ): number {
        const i = this.siguiente;
        this.siguiente = (this.siguiente + 1) % this.limite;
        const k = i * 3;
        this.pos[k] = x;
        this.pos[k + 1] = y;
        this.pos[k + 2] = z;
        this.vel[k] = vx;
        this.vel[k + 1] = vy;
        this.vel[k + 2] = vz;
        this.base[k] = color[0];
        this.base[k + 1] = color[1];
        this.base[k + 2] = color[2];
        this.vida[i] = vida;
        this.vidaMaxima[i] = vida;
        this.tipo[i] = tipo;
        this.freno[i] = freno;
        this.gravedad[i] = gravedad;

        return i;
    }

    private lanzarCohete(): void {
        const x = azar(-13, 13);
        const z = azar(-7, -2);
        const h = azar(8.5, 14);
        const y0 = Math.max(1, h - 6);
        const i = this.nacer(
            x,
            y0,
            z,
            azar(-0.6, 0.6),
            Math.sqrt(2 * 9 * (h - y0)),
            azar(-0.3, 0.3),
            6,
            [1.4, 1.1, 0.7],
            COHETE,
            0,
            9,
        );
        this.colorDelCohete[i] = Math.floor(azar(0, COLORES_FUEGO.length));
    }

    private estallar(i: number): void {
        const k = i * 3;
        const color = COLORES_FUEGO[this.colorDelCohete[i]];
        const segundo = Math.random() < 0.4 ? elegir(COLORES_FUEGO) : color;
        const cantidad = Math.floor(azar(110, 170));
        const rapidez = azar(3.8, 5);
        const [x, y, z] = [this.pos[k], this.pos[k + 1], this.pos[k + 2]];
        for (let j = 0; j < cantidad; j++) {
            const u = azar(-1, 1);
            const a = azar(0, Math.PI * 2);
            const s = Math.sqrt(1 - u * u);
            const sp = rapidez * azar(0.92, 1.05);
            this.nacer(
                x,
                y,
                z,
                Math.cos(a) * s * sp,
                u * sp,
                Math.sin(a) * s * sp,
                azar(1.5, 2.3),
                j % 3 ? color : segundo,
            );
        }
        if (this.sorteando)
            sfx((t) => {
                boom(t, 0.22);
                if (Math.random() < 0.35) crackle(t + 0.4, 14, 0.05);
            });
    }

    private actualizarParticulas(dt: number, t: number): void {
        for (let i = 0; i < this.limite; i++) {
            const k = i * 3;
            if (this.vida[i] <= 0) {
                this.col[k] = this.col[k + 1] = this.col[k + 2] = 0;
                continue;
            }
            this.vida[i] -= dt;
            const tipo = this.tipo[i];
            if (tipo === COHETE) {
                this.vel[k + 1] -= this.gravedad[i] * dt;
                for (let c = 0; c < 3; c++)
                    this.pos[k + c] += this.vel[k + c] * dt;
                this.nacer(
                    this.pos[k],
                    this.pos[k + 1],
                    this.pos[k + 2],
                    azar(-0.2, 0.2),
                    azar(-0.6, -0.1),
                    azar(-0.2, 0.2),
                    0.45,
                    [0.9, 0.6, 0.3],
                    ESTELA,
                    2,
                    1,
                );
                if (this.vel[k + 1] <= 0.6) {
                    this.estallar(i);
                    this.vida[i] = 0;
                }
                for (let c = 0; c < 3; c++)
                    this.col[k + c] = this.base[k + c] * 1.4;
                continue;
            }
            const freno = 1 - this.freno[i] * dt;
            this.vel[k] *= freno;
            this.vel[k + 1] = this.vel[k + 1] * freno - this.gravedad[i] * dt;
            this.vel[k + 2] *= freno;
            for (let c = 0; c < 3; c++) this.pos[k + c] += this.vel[k + c] * dt;
            const brillo = brilloDeChispa(
                this.vida[i],
                this.vidaMaxima[i],
                tipo === ESTELA ? 'estela' : 'chispa',
                Math.random(),
            );
            for (let c = 0; c < 3; c++)
                this.col[k + c] = this.base[k + c] * brillo;
        }
        this.fuegos.geometry.attributes.position.needsUpdate = true;
        this.fuegos.geometry.attributes.color.needsUpdate = true;

        // Las chispas que escriben el número
        const X = this.texto;
        if (!X) return;
        const ahora = (performance.now() - X.inicio) / 1000;
        for (let i = 0; i < X.n; i++) {
            const k = i * 3;
            const p = limitar((ahora - X.demoras[i]) / X.duracion, 0, 1);
            const salida = 1 - Math.pow(1 - Math.min(p / 0.32, 1), 3);
            const m = suave(limitar((p - 0.22) / 0.78, 0, 1));
            for (let c = 0; c < 3; c++) {
                const b = X.centro[c] + X.direcciones[k + c] * X.radio * salida;
                X.pos[k + c] = b + (X.destinos[k + c] - b) * m;
            }
            const brillo =
                p <= 0
                    ? 0
                    : p < 1
                      ? 1.1
                      : (0.6 + 0.25 * Math.sin(t * 9 + i)) * X.atenuacion.v;
            X.col[k] = DORADO[0] * brillo;
            X.col[k + 1] = DORADO[1] * brillo;
            X.col[k + 2] = DORADO[2] * brillo;
        }
        X.points.geometry.attributes.position.needsUpdate = true;
        X.points.geometry.attributes.color.needsUpdate = true;
    }

    /** Puntos del número: se dibuja el texto y se toman sus píxeles, como guía para las chispas. */
    private puntosDelTexto(
        renglones: string[],
        vista: { w: number; h: number },
        destino: THREE.Vector3,
    ): {
        mundo: THREE.Vector3[];
        xs: number[];
        paso: number;
        nitido: HTMLCanvasElement;
        ancho: number;
        alto: number;
    } {
        const F = 200;
        const { maxW, lineH } = layoutText(renglones, F);
        const cw = Math.ceil(maxW + 60);
        const ch = Math.ceil(lineH * renglones.length + 40);
        const dibujar = (brillante: boolean) => {
            const lienzo = document.createElement('canvas');
            lienzo.width = cw;
            lienzo.height = ch;
            const ctx = lienzo.getContext('2d') as CanvasRenderingContext2D;
            ctx.font = `900 ${F}px Montserrat, sans-serif`;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            if (brillante) {
                const oro = ctx.createLinearGradient(0, 0, 0, ch);
                oro.addColorStop(0, '#fffbe8');
                oro.addColorStop(0.5, '#ffd97a');
                oro.addColorStop(1, '#e8a93a');
                ctx.fillStyle = oro;
                ctx.shadowColor = 'rgba(255,190,80,.85)';
                ctx.shadowBlur = 18;
            } else {
                ctx.fillStyle = '#fff';
            }
            renglones.forEach((renglon, i) =>
                ctx.fillText(renglon, cw / 2, 20 + lineH * (i + 0.5)),
            );

            return lienzo;
        };
        const datos = (
            dibujar(false).getContext('2d') as CanvasRenderingContext2D
        ).getImageData(0, 0, cw, ch).data;
        const escala = Math.min(
            (0.86 * vista.w) / cw,
            ((renglones.length > 1 ? 0.46 : 0.34) * vista.h) / ch,
        );
        let paso = 3;
        let puntos: [number, number][] = [];
        for (;;) {
            puntos = [];
            for (let y = 0; y < ch; y += paso)
                for (let x = 0; x < cw; x += paso)
                    if (datos[(y * cw + x) * 4 + 3] > 150) puntos.push([x, y]);
            if (puntos.length <= 2600) break;
            paso++;
        }
        const derecha = new THREE.Vector3().setFromMatrixColumn(
            this.camera.matrixWorld,
            0,
        );
        const arriba = new THREE.Vector3().setFromMatrixColumn(
            this.camera.matrixWorld,
            1,
        );
        const mundo = puntos.map(([x, y]) =>
            destino
                .clone()
                .addScaledVector(derecha, (x - cw / 2) * escala)
                .addScaledVector(arriba, (ch / 2 - y) * escala),
        );

        return {
            mundo,
            xs: puntos.map(([x]) => x / cw),
            paso: paso * escala,
            nitido: dibujar(true),
            ancho: cw * escala,
            alto: ch * escala,
        };
    }

    private armarTextoDeChispas(
        guia: { mundo: THREE.Vector3[]; xs: number[]; paso: number },
        destino: THREE.Vector3,
        vista: { w: number; h: number },
    ): void {
        const n = guia.mundo.length;
        const geometria = new THREE.BufferGeometry();
        const pos = new Float32Array(n * 3);
        const col = new Float32Array(n * 3);
        const destinos = new Float32Array(n * 3);
        const direcciones = new Float32Array(n * 3);
        const demoras = new Float32Array(n);
        guia.mundo.forEach((p, i) => {
            destinos.set([p.x, p.y, p.z], i * 3);
            pos.set([destino.x, destino.y, destino.z], i * 3);
            const u = azar(-1, 1);
            const a = azar(0, Math.PI * 2);
            const s = Math.sqrt(1 - u * u);
            direcciones.set([Math.cos(a) * s, u, Math.sin(a) * s * 0.4], i * 3);
            demoras[i] = 0.18 * guia.xs[i] + azar(0, 0.12);
        });
        geometria.setAttribute(
            'position',
            new THREE.BufferAttribute(pos, 3).setUsage(THREE.DynamicDrawUsage),
        );
        geometria.setAttribute(
            'color',
            new THREE.BufferAttribute(col, 3).setUsage(THREE.DynamicDrawUsage),
        );
        const points = new THREE.Points(
            geometria,
            new THREE.PointsMaterial({
                map: this.texturaPunto,
                size: guia.paso * 1.5,
                vertexColors: true,
                transparent: true,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            }),
        );
        points.frustumCulled = false;
        this.scene.add(points);
        this.texto = {
            points,
            pos,
            col,
            destinos,
            direcciones,
            demoras,
            n,
            centro: [destino.x, destino.y, destino.z],
            radio: Math.min(vista.w * 0.3, 3.5),
            inicio: performance.now(),
            duracion: 1.15,
            atenuacion: { v: 1 },
        };
    }
}

export default function crearAnioNuevo(): Escena {
    return new AnioNuevo();
}
