import * as THREE from 'three';
import { EffectComposer } from 'three/examples/jsm/postprocessing/EffectComposer.js';
import { OutputPass } from 'three/examples/jsm/postprocessing/OutputPass.js';
import { RenderPass } from 'three/examples/jsm/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/examples/jsm/postprocessing/UnrealBloomPass.js';
import { Animador } from '../animador';
import type { Escena } from '../escena';
import { esAnimablePorCifra } from '../numeros';
import {
    bell,
    chord,
    glock,
    jingleMelody,
    sfx,
    Sound,
    thunk,
    tone,
    whoosh,
} from '../sonido';
import { canvasTex, liberar, makePoints, radialTex } from '../tres';
import {
    armarCartel,
    MAXIMO_DE_TRAZOS_POR_CIFRA,
    puntoSobreElMarco,
    trazosDelCartel,
} from './cartel';
import { CALIDA, COLORES_DE_LUCES, DORADA, mostrarComoTexto } from './comun';
import './luces.css';
import {
    DESORDEN_MS,
    duracionDeLaRevelacion,
    pasoEntreCifras,
    TRAZOS_MS,
    VUELO_MS,
} from './ritmo';

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/** Altura de la cámara y del punto que mira durante la revelación: el cartel se arma a esa altura. */
const ALTURA_DEL_CARTEL = 3.0;
/** Trazos como máximo: los de 18 cifras que más trazos necesitan. */
const MAXIMO_DE_TRAZOS = 18 * MAXIMO_DE_TRAZOS_POR_CIFRA;
/** Lamparitas como máximo: las del árbol más las que salen de la estrella si hacen falta. */
const MAXIMO_DE_LAMPARITAS = 1000;

type Papel = 'tree' | 'digit' | 'frame' | 'extra';
type Modo = 'idle' | 'count' | 'go' | 'reveal' | 'final';

interface Lamparita {
    x: number;
    y: number;
    z: number;
    angle: number;
    color: THREE.Color;
    to: THREE.Color;
    mix: number;
    size: number;
    alpha: number;
    phase: number;
    order: number;
    role: Papel;
    k: number;
}

/**
 * Navidad · Árbol de luces en 3D: un árbol de guirnaldas que gira en una plaza nevada. Se
 * enciende por pisos con la cuenta, estalla la estrella en el ¡YA! y, con el resultado, las
 * lamparitas vuelan hacia la cámara a formar el número con un marco de luces doradas.
 */
class Luces3D implements Escena {
    private raiz!: HTMLElement;
    private renderer: THREE.WebGLRenderer | null = null;
    private readonly scene = new THREE.Scene();
    private readonly camera = new THREE.PerspectiveCamera(40, 16 / 9, 0.1, 100);
    private readonly cam = { y: 2.2, ly: 2.75, z: 11.5 };
    private readonly animador = new Animador();
    private composer!: EffectComposer;
    private bloom!: UnrealBloomPass;
    private aliviado = false;
    private densidad = 1;
    private warm!: THREE.PointLight;
    private snow!: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private readonly snowCount = 240;
    private snowSpeed!: Float32Array;
    private snowPhase!: Float32Array;
    private tree!: THREE.Group;
    private lineMat!: THREE.LineBasicMaterial;
    private bulbs: Lamparita[] = [];
    private mesh!: THREE.InstancedMesh<
        THREE.SphereGeometry,
        THREE.MeshBasicMaterial
    >;
    private star!: THREE.Mesh;
    private starY = 0;
    private readonly starState = { scale: 1, alpha: 1 };
    private ring!: THREE.Mesh;
    private ringMat!: THREE.MeshBasicMaterial;
    private trazos!: THREE.InstancedMesh<
        THREE.CylinderGeometry,
        THREE.MeshBasicMaterial
    >;
    private modo: Modo = 'idle';
    private encendidos = 0;
    private readonly giro = { velocidad: 0.2 };
    private readonly tmpColor = new THREE.Color();
    private readonly tmpMat = new THREE.Matrix4();
    private readonly tmpPos = new THREE.Vector3();
    private readonly tmpScale = new THREE.Vector3();
    private readonly quat = new THREE.Quaternion();
    private last = 0;
    private cuadro = 0;
    private observador: ResizeObserver | null = null;
    private bus: GainNode | null = null;

    montar(raiz: HTMLElement): void {
        this.raiz = raiz;
        raiz.innerHTML = '<div class="vignette"></div>';
        const renderer = new THREE.WebGLRenderer({
            antialias: true,
            powerPreference: 'high-performance',
        });
        this.renderer = renderer;
        this.densidad = Math.min(window.devicePixelRatio, 2);
        renderer.setPixelRatio(this.densidad);
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.domElement.className = 'c-canvas';
        raiz.prepend(renderer.domElement);

        const scene = this.scene;
        scene.background = canvasTex(4, 256, (ctx, w, h) => {
            const cielo = ctx.createLinearGradient(0, 0, 0, h);
            cielo.addColorStop(0, '#010509');
            cielo.addColorStop(0.6, '#062319');
            cielo.addColorStop(1, '#020a07');
            ctx.fillStyle = cielo;
            ctx.fillRect(0, 0, w, h);
        });
        scene.fog = new THREE.Fog(0x03110b, 14, 34);

        scene.add(new THREE.HemisphereLight(0x8fb0ff, 0x0a1a10, 0.6));
        const luna = new THREE.DirectionalLight(0xbcd0ff, 0.7);
        luna.position.set(-4, 8, 6);
        scene.add(luna);
        this.warm = new THREE.PointLight(0xffc77a, 2.5, 7, 1.6);
        this.warm.position.set(0, 1.2, 0.5);
        scene.add(this.warm);

        const groundAlpha = canvasTex(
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
                degrade.addColorStop(0.6, '#999');
                degrade.addColorStop(1, '#000');
                ctx.fillStyle = degrade;
                ctx.fillRect(0, 0, w, h);
            },
            false,
        );
        const suelo = new THREE.Mesh(
            new THREE.CircleGeometry(10, 64),
            new THREE.MeshStandardMaterial({
                color: 0x7d8ea8,
                roughness: 1,
                alphaMap: groundAlpha,
                transparent: true,
            }),
        );
        suelo.rotation.x = -Math.PI / 2;
        scene.add(suelo);

        const verde = new THREE.MeshStandardMaterial({
            color: 0x0b2c1b,
            roughness: 1,
            flatShading: true,
        });
        (
            [
                [-5.5, -4, 1.5],
                [-7.5, -7, 2],
                [5.8, -5, 1.7],
                [8, -8, 2.2],
                [-3.6, -8.5, 1.3],
                [3.2, -9, 1.6],
            ] as const
        ).forEach(([x, z, escala]) => {
            const pino = new THREE.Group();
            [0.9, 0.68, 0.46].forEach((r, i) => {
                const cono = new THREE.Mesh(
                    new THREE.ConeGeometry(r, 1.2, 8),
                    verde,
                );
                cono.position.y = 0.7 + i * 0.6;
                pino.add(cono);
            });
            pino.position.set(x, 0, z);
            pino.scale.setScalar(escala);
            scene.add(pino);
        });

        const punto = radialTex();
        scene.add(
            makePoints(
                320,
                new THREE.PointsMaterial({
                    map: punto,
                    size: 0.25,
                    color: 0xdfe9ff,
                    transparent: true,
                    opacity: 0.8,
                    depthWrite: false,
                    fog: false,
                }),
                (_, v) => v.set(azar(-40, 40), azar(4, 26), azar(-38, -30)),
            ),
        );
        this.snow = makePoints(
            this.snowCount,
            new THREE.PointsMaterial({
                map: punto,
                size: 0.13,
                transparent: true,
                opacity: 0.85,
                depthWrite: false,
            }),
            (_, v) => v.set(azar(-9, 9), azar(-0.5, 9), azar(-6, 4)),
        );
        this.snowSpeed = Float32Array.from({ length: this.snowCount }, () =>
            azar(0.3, 0.8),
        );
        this.snowPhase = Float32Array.from({ length: this.snowCount }, () =>
            azar(0, 6.28),
        );
        scene.add(this.snow);

        this.armarArbol();
        this.armarTrazos();

        // Resplandor de las lamparitas
        this.composer = new EffectComposer(renderer);
        this.composer.addPass(new RenderPass(scene, this.camera));
        this.bloom = new UnrealBloomPass(
            new THREE.Vector2(512, 512),
            0.8,
            0.35,
            0.82,
        );
        this.composer.addPass(this.bloom);
        this.composer.addPass(new OutputPass());

        this.observador = new ResizeObserver(() => this.redimensionar());
        this.observador.observe(raiz);
        this.redimensionar();
        this.last = performance.now();
        const avanzar = () => {
            this.cuadro = requestAnimationFrame(avanzar);
            this.dibujarCuadro();
        };
        avanzar();
    }

    cuenta(valor: number): void {
        if (valor > 0) {
            this.modo = 'count';
            this.encendidos = 4 - valor;
            sfx((t) => {
                thunk(t);
                bell([523.25, 659.25, 783.99][3 - valor], t + 0.02, 0.12, 1.2);
            });
            return;
        }

        this.modo = 'go';
        this.animador.animar(this.giro, {
            velocidad: 1.5,
            duration: 700,
            ease: 'inQuad',
        });
        this.ring.scale.setScalar(0.3);
        this.animador.animar(this.ring.scale, {
            x: 7,
            y: 7,
            duration: 1100,
            ease: 'outCubic',
        });
        this.animador.animar(this.ringMat, {
            opacity: [
                { to: 1, duration: 80 },
                { to: 0, duration: 1000 },
            ],
        });
        this.animador.animar(this.starState, {
            scale: [
                { to: 1.8, duration: 160 },
                { to: 1.2, duration: 500 },
            ],
        });
        this.animador.animar(this.bloom, {
            strength: [
                { to: 1.6, duration: 150 },
                { to: 1, duration: 700 },
            ],
        });
        sfx((t) => {
            chord([1046.5, 1318.5, 1568], t, 0.1);
            whoosh(t, 0.7, 500, 6000, 0.12);
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            const notas = [1046.5, 1174.7, 1318.5, 1568, 1760, 2093];
            for (let i = 0; i < 40; i++)
                glock(
                    notas[Math.floor(Math.random() * notas.length)],
                    t + 0.35 + i * 0.085,
                    0.06,
                    this.bus,
                );
        });
    }

    async revelar(carton: string): Promise<void> {
        // El cartel se dibuja solo con la placa de video: sin ella, la falla pasa la pantalla al Clásico
        if (this.renderer?.getContext().isContextLost())
            throw new Error('Se perdió el contexto de la placa de video.');

        Sound.fade(this.bus, 200);
        // Se frena el árbol y las lamparitas pasan a coordenadas del mundo
        const theta = this.tree.rotation.y;
        const cos = Math.cos(theta);
        const sin = Math.sin(theta);
        for (const b of this.bulbs) {
            const x = b.x * cos + b.z * sin;
            const z = -b.x * sin + b.z * cos;
            b.x = x;
            b.z = z;
        }
        this.giro.velocidad = 0;
        this.tree.remove(this.mesh);
        this.scene.add(this.mesh);
        this.animador.animar(this.cam, {
            y: ALTURA_DEL_CARTEL,
            ly: ALTURA_DEL_CARTEL,
            duration: 900,
            ease: 'inOutCubic',
        });
        this.modo = 'reveal';
        this.animador.animar(this.lineMat, { opacity: 0, duration: 800 });
        this.animador.animar(this.starState, {
            alpha: 0,
            scale: 2.2,
            duration: 700,
            ease: 'outQuad',
        });
        this.animador.animar(this.warm, { intensity: 0.8, duration: 900 });

        if (!esAnimablePorCifra(carton)) {
            this.bulbs.forEach((b) => {
                b.role = 'extra';
                this.animador.animar(b, {
                    alpha: 0,
                    y: b.y - 0.6,
                    duration: 800,
                    ease: 'outQuad',
                });
            });
            mostrarComoTexto(this.raiz, carton, this.animador);
            sfx((t) => {
                chord([523.25, 659.25, 783.99, 1046.5], t + 0.3, 0.1);
                jingleMelody(t + 0.6);
            });
            await this.animador.esperar(1300);
            this.modo = 'final';
            return;
        }

        // Mismo armado que la versión 2D, pasado a coordenadas del mundo en el plano z = 0
        const W = this.raiz.clientWidth;
        const H = this.raiz.clientHeight;
        const { puntos, paso, marco } = armarCartel(carton, W / H, 0.044, {
            ancho: 0.74,
            alto: 0.46,
        });
        const altoDelMundo =
            2 * this.cam.z * Math.tan(THREE.MathUtils.degToRad(20));
        const alMundo = (x: number, y: number) => ({
            x: x * altoDelMundo,
            y: ALTURA_DEL_CARTEL + (0.5 - y) * altoDelMundo,
        });
        const destinos = puntos.map((p, indice) => ({
            ...alMundo(p.x, p.y),
            k: p.k,
            indice,
        }));
        const esquina0 = alMundo(marco.x0, marco.y0);
        const esquina1 = alMundo(marco.x1, marco.y1);
        const perimetroEnPantalla =
            2 * (marco.x1 - marco.x0) + 2 * (marco.y1 - marco.y0);
        const cantidadDelMarco = Math.floor(
            perimetroEnPantalla / Math.max(0.62 * paso, 0.024),
        );
        while (
            this.bulbs.length <
            Math.min(MAXIMO_DE_LAMPARITAS, destinos.length + cantidadDelMarco)
        )
            this.bulbs.push(
                this.nuevaLamparita(
                    azar(-0.05, 0.05),
                    this.starY,
                    azar(-0.05, 0.05),
                    DORADA,
                ),
            );

        const separacion = paso * altoDelMundo;
        const tamanoCifra = (separacion * 0.21) / 0.05;
        const tamanoMarco = (separacion * 0.14) / 0.05;
        const mezcla = [...this.bulbs].sort(() => Math.random() - 0.5);
        const deCifras = mezcla.splice(0, destinos.length);
        const ordenados = [...destinos].sort((a, b) => a.x - b.x || b.y - a.y);
        deCifras.sort((a, b) => a.x - b.x || b.y - a.y);
        const delMarco = mezcla.splice(0, cantidadDelMarco);
        const sobrantes = mezcla;
        const perimetro =
            2 * (esquina1.x - esquina0.x) + 2 * (esquina0.y - esquina1.y);
        const destinosDelMarco = Array.from(
            { length: delMarco.length },
            (_, i) => ({
                ...puntoSobreElMarco(
                    esquina0.x,
                    esquina1.y,
                    esquina1.x,
                    esquina0.y,
                    (i / delMarco.length) * perimetro,
                ),
                i,
            }),
        );
        const angulo = (x: number, y: number) =>
            Math.atan2(y - ALTURA_DEL_CARTEL, x);
        destinosDelMarco.sort((a, b) => angulo(a.x, a.y) - angulo(b.x, b.y));
        delMarco.sort((a, b) => angulo(a.x, a.y) - angulo(b.x, b.y));
        const espera = pasoEntreCifras(carton.length);

        deCifras.forEach((b, i) => {
            const destino = ordenados[i];
            b.role = 'digit';
            b.to.set(CALIDA);
            this.animador.animar(b, {
                x: destino.x,
                y: destino.y,
                z: [
                    { to: azar(1, 3), duration: VUELO_MS / 2, ease: 'outQuad' },
                    { to: 0, duration: VUELO_MS / 2, ease: 'inQuad' },
                ],
                mix: 1,
                size: tamanoCifra,
                duration: VUELO_MS,
                delay: destino.k * espera + azar(0, DESORDEN_MS),
                ease: 'inOutCubic',
            });
        });
        delMarco.forEach((b, i) => {
            const destino = destinosDelMarco[i];
            b.role = 'frame';
            b.k = destino.i;
            b.to.set(DORADA);
            this.animador.animar(b, {
                x: destino.x,
                y: destino.y,
                z: [
                    {
                        to: azar(0.5, 2),
                        duration: VUELO_MS / 2,
                        ease: 'outQuad',
                    },
                    { to: 0, duration: VUELO_MS / 2, ease: 'inQuad' },
                ],
                mix: 1,
                size: tamanoMarco,
                duration: VUELO_MS,
                delay: azar(150, 650),
                ease: 'inOutCubic',
            });
        });
        sobrantes.forEach((b) => {
            b.role = 'extra';
            this.animador.animar(b, {
                alpha: 0,
                y: b.y - 0.6,
                duration: 800,
                ease: 'outQuad',
            });
        });

        // Trazos entre lamparitas vecinas: el número se lee como un cartel luminoso
        const segmentos = trazosDelCartel(puntos).map(
            ([a, b]) => [destinos[a], destinos[b]] as const,
        );
        void this.animador
            .esperar(TRAZOS_MS)
            .then(() => this.agregarTrazos(segmentos, separacion * 0.09));

        sfx((t) => {
            const notas = [523.25, 587.33, 659.25, 783.99, 880];
            for (let i = 0; i < 26; i++)
                tone(
                    notas[i % 5] * Math.pow(2, Math.min(2, Math.floor(i / 9))),
                    t + 0.15 + i * 0.065,
                    { vol: 0.07, decay: 0.3 },
                );
            chord([523.25, 659.25, 783.99, 1046.5], t + 1.95, 0.1);
            jingleMelody(t + 2.2);
        });
        await this.animador.esperar(duracionDeLaRevelacion(carton.length));
        this.modo = 'final';
    }

    /** Equipo lento: resolución 1:1, sin resplandor y la mitad de los copos. */
    aliviar(): void {
        if (!this.renderer) return;

        this.aliviado = true;
        this.densidad = 1;
        this.renderer.setPixelRatio(1);
        this.snow.geometry.setDrawRange(0, Math.floor(this.snowCount / 2));
        this.redimensionar();
    }

    desmontar(): void {
        cancelAnimationFrame(this.cuadro);
        this.observador?.disconnect();
        this.animador.detener();
        Sound.fade(this.bus, 100);
        this.bus = null;
        (this.scene.background as THREE.Texture | null)?.dispose();
        this.bloom?.dispose();
        this.composer?.dispose();
        liberar(this.scene, this.renderer);
        this.renderer = null;
        this.raiz.replaceChildren();
    }

    private nuevaLamparita(
        x: number,
        y: number,
        z: number,
        color: string,
    ): Lamparita {
        return {
            x,
            y,
            z,
            angle: Math.atan2(z, x),
            color: new THREE.Color(color),
            to: new THREE.Color(CALIDA),
            mix: 0,
            size: 1,
            alpha: 1,
            phase: azar(0, Math.PI * 2),
            order: y < 1.25 ? 0 : y < 2.5 ? 1 : 2,
            role: 'tree',
            k: 0,
        };
    }

    /** El árbol: guirnaldas que bajan de la punta hasta la base y una espiral de luz cálida. */
    private armarArbol(): void {
        this.tree = new THREE.Group();
        this.scene.add(this.tree);
        const PUNTA = 3.75;
        const RADIO = 1.6;
        const GUIRNALDAS = 22;
        const POR_GUIRNALDA = 14;
        this.starY = PUNTA + 0.25;
        const puntos: { x: number; y: number; z: number; color: string }[] = [];
        const lineas: number[] = [];
        for (let g = 0; g < GUIRNALDAS; g++) {
            const a = (g / GUIRNALDAS) * Math.PI * 2;
            let previo = [0, PUNTA, 0];
            for (let j = 1; j <= POR_GUIRNALDA; j++) {
                const u = j / POR_GUIRNALDA;
                const r = RADIO * u - Math.sin(u * Math.PI) * 0.06;
                const p = {
                    x: Math.cos(a) * r,
                    y: PUNTA - u * (PUNTA - 0.15),
                    z: Math.sin(a) * r,
                    color: COLORES_DE_LUCES[
                        (g * 3 + j) % COLORES_DE_LUCES.length
                    ],
                };
                puntos.push(p);
                lineas.push(...previo, p.x, p.y, p.z);
                previo = [p.x, p.y, p.z];
            }
        }
        for (let i = 0; i < 70; i++) {
            const u = (i + 0.5) / 70;
            const r = RADIO * u + 0.06;
            const a = u * Math.PI * 2 * 4.5;
            puntos.push({
                x: Math.cos(a) * r,
                y: PUNTA - u * (PUNTA - 0.2),
                z: Math.sin(a) * r,
                color: '#ffc46b',
            });
        }
        const geometriaDeLineas = new THREE.BufferGeometry();
        geometriaDeLineas.setAttribute(
            'position',
            new THREE.Float32BufferAttribute(lineas, 3),
        );
        this.lineMat = new THREE.LineBasicMaterial({
            color: 0x3d6b4c,
            transparent: true,
            opacity: 0.5,
        });
        this.tree.add(new THREE.LineSegments(geometriaDeLineas, this.lineMat));
        this.bulbs = puntos.map((p) =>
            this.nuevaLamparita(p.x, p.y, p.z, p.color),
        );

        this.mesh = new THREE.InstancedMesh(
            new THREE.SphereGeometry(1, 12, 8),
            new THREE.MeshBasicMaterial({ toneMapped: false }),
            MAXIMO_DE_LAMPARITAS,
        );
        this.mesh.frustumCulled = false;
        const negro = new THREE.Color(0, 0, 0);
        for (let i = 0; i < MAXIMO_DE_LAMPARITAS; i++)
            this.mesh.setColorAt(i, negro);
        this.tree.add(this.mesh);

        const forma = new THREE.Shape();
        for (let i = 0; i < 10; i++) {
            const r = i % 2 ? 0.14 : 0.34;
            const a = Math.PI / 2 + (i * Math.PI) / 5;
            if (i === 0) forma.moveTo(Math.cos(a) * r, Math.sin(a) * r);
            else forma.lineTo(Math.cos(a) * r, Math.sin(a) * r);
        }
        const estrella = new THREE.ExtrudeGeometry(forma, {
            depth: 0.08,
            bevelEnabled: true,
            bevelThickness: 0.02,
            bevelSize: 0.02,
            bevelSegments: 1,
        });
        estrella.center();
        this.star = new THREE.Mesh(
            estrella,
            new THREE.MeshBasicMaterial({
                color: new THREE.Color(2.4, 1.8, 0.55),
                toneMapped: false,
            }),
        );
        this.star.position.y = this.starY;
        this.tree.add(this.star);
        this.ringMat = new THREE.MeshBasicMaterial({
            color: new THREE.Color(2, 1.6, 0.8),
            toneMapped: false,
            transparent: true,
            opacity: 0,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
            side: THREE.DoubleSide,
        });
        this.ring = new THREE.Mesh(
            new THREE.RingGeometry(0.92, 1, 96),
            this.ringMat,
        );
        this.ring.position.set(0, this.starY, 0.4);
        this.scene.add(this.ring);
    }

    /**
     * Los trazos del cartel se preparan al montar, vacíos: así el navegador compila su shader
     * durante la carga y no en plena revelación, donde congelaba la pantalla más de un segundo.
     */
    private armarTrazos(): void {
        const material = new THREE.MeshBasicMaterial({
            color: new THREE.Color(1.5, 1.15, 0.65),
            toneMapped: false,
            transparent: true,
            opacity: 0,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        });
        this.trazos = new THREE.InstancedMesh(
            new THREE.CylinderGeometry(1, 1, 1, 6, 1, true),
            material,
            MAXIMO_DE_TRAZOS,
        );
        this.trazos.count = 0;
        this.trazos.frustumCulled = false;
        this.scene.add(this.trazos);
    }

    private agregarTrazos(
        segmentos: (readonly [
            { x: number; y: number },
            { x: number; y: number },
        ])[],
        radio: number,
    ): void {
        if (!this.renderer || !segmentos.length) return;

        const arriba = new THREE.Vector3(0, 1, 0);
        const direccion = new THREE.Vector3();
        const medio = new THREE.Vector3();
        const giro = new THREE.Quaternion();
        const matriz = new THREE.Matrix4();
        const escala = new THREE.Vector3();
        const cantidad = Math.min(segmentos.length, MAXIMO_DE_TRAZOS);
        segmentos.slice(0, cantidad).forEach(([a, b], i) => {
            direccion.set(b.x - a.x, b.y - a.y, 0);
            const largo = direccion.length();
            direccion.normalize();
            giro.setFromUnitVectors(arriba, direccion);
            matriz.compose(
                medio.set((a.x + b.x) / 2, (a.y + b.y) / 2, -0.02),
                giro,
                escala.set(radio, largo, radio),
            );
            this.trazos.setMatrixAt(i, matriz);
        });
        this.trazos.count = cantidad;
        this.trazos.instanceMatrix.needsUpdate = true;
        this.animador.animar(this.trazos.material, {
            opacity: 0.6,
            duration: 700,
            ease: 'outQuad',
        });
    }

    private redimensionar(): void {
        const w = this.raiz.clientWidth;
        const h = this.raiz.clientHeight;
        if (!w || !h || !this.renderer) return;

        this.renderer.setSize(w, h, false);
        this.composer.setPixelRatio(this.densidad);
        this.composer.setSize(w, h);
        this.camera.aspect = w / h;
        this.camera.updateProjectionMatrix();
    }

    private brillo(b: Lamparita, t: number): number {
        switch (this.modo) {
            case 'idle':
                return (
                    0.45 +
                    0.55 *
                        (0.5 + 0.5 * Math.sin(t * 2.4 + b.phase)) *
                        (0.6 + 0.4 * Math.sin(t * 1.3 - b.y * 3))
                );
            case 'count':
                return b.order < this.encendidos
                    ? 0.85 + 0.15 * Math.sin(t * 10 + b.phase)
                    : 0.1;
            case 'go':
                return (
                    0.2 +
                    0.8 *
                        Math.pow(
                            0.5 +
                                0.5 * Math.sin(t * 14 - b.y * 6 + b.angle * 2),
                            2,
                        )
                );
            default:
                if (b.role === 'digit')
                    return b.alpha * (0.88 + 0.12 * Math.sin(t * 3 + b.phase));
                if (b.role === 'frame')
                    return (
                        b.alpha *
                        ((b.k + Math.floor(t * 9)) % 3 === 0 ? 1 : 0.3)
                    );
                return b.alpha * 0.5;
        }
    }

    private dibujarCuadro(): void {
        if (!this.renderer) return;

        const ahora = performance.now();
        const dt = Math.min(0.05, (ahora - this.last) / 1000);
        this.last = ahora;
        const t = ahora / 1000;
        this.tree.rotation.y += dt * this.giro.velocidad;
        this.star.rotation.y = -this.tree.rotation.y + Math.sin(t * 0.9) * 0.3;
        this.star.scale.setScalar(
            Math.max(0.0001, this.starState.scale * this.starState.alpha),
        );
        const { tmpColor, tmpMat, tmpPos, tmpScale, quat } = this;
        for (let i = 0; i < this.bulbs.length; i++) {
            const b = this.bulbs[i];
            const brillo = this.brillo(b, t);
            tmpColor
                .copy(b.color)
                .lerp(b.to, b.mix)
                .multiplyScalar(0.08 + brillo * 1.45);
            this.mesh.setColorAt(i, tmpColor);
            const escala = Math.max(
                0.0001,
                0.05 * b.size * (0.8 + 0.3 * brillo) * b.alpha,
            );
            tmpMat.compose(
                tmpPos.set(b.x, b.y, b.z),
                quat,
                tmpScale.set(escala, escala, escala),
            );
            this.mesh.setMatrixAt(i, tmpMat);
        }
        this.mesh.count = this.bulbs.length;
        this.mesh.instanceMatrix.needsUpdate = true;
        if (this.mesh.instanceColor) this.mesh.instanceColor.needsUpdate = true;

        const copos = this.snow.geometry.attributes.position
            .array as Float32Array;
        for (let i = 0; i < this.snowCount; i++) {
            copos[i * 3 + 1] -= this.snowSpeed[i] * dt;
            copos[i * 3] += Math.sin(t * 0.8 + this.snowPhase[i]) * 0.15 * dt;
            if (copos[i * 3 + 1] < -0.5) {
                copos[i * 3 + 1] = 9;
                copos[i * 3] = azar(-9, 9);
            }
        }
        this.snow.geometry.attributes.position.needsUpdate = true;
        this.camera.position.set(0, this.cam.y, this.cam.z);
        this.camera.lookAt(0, this.cam.ly, 0);
        if (this.aliviado) this.renderer.render(this.scene, this.camera);
        else this.composer.render();
    }
}

export default function crearLuces3D(): Escena {
    return new Luces3D();
}
