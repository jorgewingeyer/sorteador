import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { Animador } from '../animador';
import type { Escena } from '../escena';
import { starPath } from '../lienzo';
import { agruparCifras } from '../numeros';
import {
    bell,
    chord,
    jingleMelody,
    pop,
    sfx,
    sleighShake,
    Sound,
    sparkles,
    whoosh,
} from '../sonido';
import {
    canvasTex,
    liberar,
    makePoints,
    radialTex,
    recompilar,
    Sparks,
    sparkTex,
    verticalFade,
} from '../tres';
import './regalo.css';

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/** Separación entre grupos de cifras: un espacio de media letra. */
const ESPACIO_ENTRE_GRUPOS = ' ';

function papelDeRegalo(): THREE.CanvasTexture {
    return canvasTex(512, 512, (ctx, w, h) => {
        ctx.fillStyle = '#a30d24';
        ctx.fillRect(0, 0, w, h);
        ctx.fillStyle = 'rgba(255,255,255,0.045)';
        for (let x = -h; x < w; x += 72) {
            ctx.beginPath();
            ctx.moveTo(x, 0);
            ctx.lineTo(x + 36, 0);
            ctx.lineTo(x + 36 + h, h);
            ctx.lineTo(x + h, h);
            ctx.closePath();
            ctx.fill();
        }
        ctx.fillStyle = '#f2c95c';
        for (let fila = 0; fila < 8; fila++) {
            for (let columna = 0; columna < 8; columna++) {
                starPath(
                    ctx,
                    columna * 64 + (fila % 2 ? 48 : 16),
                    fila * 64 + 32,
                    10,
                    4.5,
                    5,
                );
                ctx.fill();
            }
        }
    });
}

interface LucesDelPino {
    points: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    base: Float32Array;
    phase: Float32Array;
    count: number;
}

/**
 * Navidad · Regalo sorpresa: una caja de regalo en una noche nevada. Salta con la cuenta,
 * tiembla mientras se espera y, con el resultado, salta la tapa y sube el número.
 */
class Regalo implements Escena {
    private raiz!: HTMLElement;
    private numero!: HTMLSpanElement;
    private renderer: THREE.WebGLRenderer | null = null;
    private readonly scene = new THREE.Scene();
    private readonly camera = new THREE.PerspectiveCamera(35, 16 / 9, 0.1, 100);
    private readonly cam = { y: 2.6, z: 10.5, ly: 2.3 };
    private readonly animador = new Animador();
    private key!: THREE.DirectionalLight;
    private pivot!: THREE.Group;
    private gift!: THREE.Group;
    private lid!: THREE.Group;
    private seam!: THREE.Mesh<THREE.BoxGeometry, THREE.MeshBasicMaterial>;
    private inner!: THREE.PointLight;
    private rayMat!: THREE.MeshBasicMaterial;
    private rays!: THREE.Group;
    private beamMat!: THREE.MeshBasicMaterial;
    private beam!: THREE.Mesh;
    private snow!: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private snowCount = 380;
    private snowSpeed!: Float32Array;
    private snowPhase!: Float32Array;
    private bokeh!: THREE.Points<THREE.BufferGeometry, THREE.PointsMaterial>;
    private bokehBase: number[][] = [];
    private bokehPhase: number[] = [];
    private burst!: Sparks;
    private fountain!: Sparks;
    private fi = 0;
    private treeLights: LucesDelPino[] = [];
    private treeStars: THREE.Mesh[] = [];
    private readonly state = { shake: 0, glow: 0, light: 0 };
    private readonly luces = { velocidad: 1 };
    private lightClock = 0;
    private idle = true;
    private opened = false;
    private fountainOn = false;
    private last = 0;
    private cuadro = 0;
    private observador: ResizeObserver | null = null;
    private bus: GainNode | null = null;

    montar(raiz: HTMLElement): void {
        this.raiz = raiz;
        raiz.innerHTML =
            '<div class="a-bg"></div><div class="a-num"><span></span></div><div class="vignette"></div>';
        this.numero = raiz.querySelector('.a-num span') as HTMLSpanElement;

        const renderer = new THREE.WebGLRenderer({
            antialias: true,
            alpha: true,
            powerPreference: 'high-performance',
        });
        this.renderer = renderer;
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = 1.05;
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFShadowMap;
        renderer.domElement.className = 'a-canvas';
        raiz.insertBefore(renderer.domElement, raiz.querySelector('.a-num'));

        const scene = this.scene;
        scene.add(new THREE.HemisphereLight(0xa9c4ff, 0x20122a, 0.8));
        const key = new THREE.DirectionalLight(0xfff1dc, 2.2);
        this.key = key;
        key.position.set(3.5, 7, 5);
        key.castShadow = true;
        key.shadow.mapSize.set(1024, 1024);
        Object.assign(key.shadow.camera, {
            left: -5,
            right: 5,
            top: 5,
            bottom: -5,
            near: 1,
            far: 20,
        });
        key.shadow.camera.updateProjectionMatrix();
        key.shadow.bias = -0.0005;
        key.shadow.radius = 4;
        scene.add(key);
        const rim = new THREE.DirectionalLight(0x7fa8ff, 1.6);
        rim.position.set(-5, 4, -6);
        scene.add(rim);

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
                degrade.addColorStop(0.55, '#bbb');
                degrade.addColorStop(1, '#000');
                ctx.fillStyle = degrade;
                ctx.fillRect(0, 0, w, h);
            },
            false,
        );
        const ground = new THREE.Mesh(
            new THREE.CircleGeometry(7, 64),
            new THREE.MeshStandardMaterial({
                color: 0xdfe8f6,
                roughness: 1,
                alphaMap: groundAlpha,
                transparent: true,
            }),
        );
        ground.rotation.x = -Math.PI / 2;
        ground.receiveShadow = true;
        scene.add(ground);

        this.armarPinos();
        this.armarCaja();
        this.armarLuzYParticulas();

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
        if (valor === 3 || (valor < 3 && this.idle)) {
            this.idle = false;
            this.animador.animar(this.gift.position, { y: 0, duration: 300 });
            const cuarto = Math.PI / 2;
            this.animador.animar(this.gift.rotation, {
                y: Math.ceil(this.gift.rotation.y / cuarto) * cuarto + 0.4,
                duration: 600,
                ease: 'outCubic',
            });
        }

        if (valor > 0) {
            const k = 4 - valor;
            this.animador.animar(this.state, {
                shake: [0.15, 0.3, 0.5][k - 1],
                duration: 200,
            });
            this.animador.animar(this.pivot.position, {
                y: [
                    { to: 0.22 + 0.1 * k, duration: 190, ease: 'outQuad' },
                    { to: 0, duration: 250, ease: 'inQuad' },
                ],
            });
            const aplastar = (a: number, b: number) => [
                { to: a, duration: 90 },
                { to: b, duration: 150 },
                { to: 1, duration: 420, ease: 'outElastic(1, .5)' },
            ];
            this.animador.animar(this.pivot.scale, {
                y: aplastar(0.84, 1.1),
                x: aplastar(1.1, 0.95),
                z: aplastar(1.1, 0.95),
            });
            sfx((t) => {
                sleighShake(t, 0.7, 8 + k * 4, 0.07 + k * 0.035);
                bell([880, 988, 1175][k - 1], t, 0.12, 0.8);
            });
            return;
        }

        // ¡YA!: la caja tiembla y se escapa luz por la tapa mientras se espera el resultado
        this.animador.animar(this.state, {
            shake: 0.85,
            glow: 1,
            light: 5,
            duration: 450,
        });
        this.animador.animar(this.luces, { velocidad: 4.5, duration: 600 });
        this.animador.animar(this.rayMat, { opacity: 0.22, duration: 500 });
        this.animador.animar(this.rays.scale, {
            y: 0.3,
            duration: 600,
            ease: 'outCubic',
        });
        sfx((t) => {
            whoosh(t, 0.9, 250, 3500, 0.16);
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            sleighShake(t, 3.5, 20, 0.1, this.bus);
        });
    }

    async revelar(carton: string): Promise<void> {
        Sound.fade(this.bus, 200);
        this.animador.animar(this.state, { shake: 0, duration: 150 });
        await this.animador.jugar(this.pivot.scale, {
            y: 0.8,
            x: 1.1,
            z: 1.1,
            duration: 220,
            ease: 'outQuad',
        });
        if (!this.renderer) return;

        this.opened = true;
        this.animador.animar(this.pivot.scale, {
            y: 1,
            x: 1,
            z: 1,
            duration: 700,
            ease: 'outElastic(1, .45)',
        });
        sfx((t) => {
            pop(t);
            sparkles(t + 0.05, 18);
            chord([523.25, 659.25, 783.99], t + 0.05, 0.1);
            jingleMelody(t + 0.5);
        });
        this.animador.animar(this.lid.position, {
            y: 11,
            x: 1.6,
            z: -4,
            duration: 1500,
            ease: 'outCubic',
        });
        this.animador.animar(this.lid.rotation, {
            x: -1.6,
            z: 1.1,
            duration: 1500,
            ease: 'outCubic',
        });
        this.animador.animar(this.state, { glow: 0, light: 14, duration: 300 });
        this.animador.animar(this.beamMat, { opacity: 0.8, duration: 500 });
        this.animador.animar(this.beam.scale, {
            x: 1,
            z: 1,
            duration: 800,
            ease: 'outCubic',
        });
        this.animador.animar(this.rayMat, { opacity: 0.5, duration: 400 });
        this.animador.animar(this.rays.scale, {
            y: 1,
            duration: 1000,
            ease: 'outCubic',
        });
        for (let i = 0; i < this.burst.n; i++) {
            const angulo = azar(0, Math.PI * 2);
            const velocidad = azar(0.4, 2.8);
            this.burst.spawn(
                i,
                azar(-0.3, 0.3),
                1.9,
                azar(-0.3, 0.3),
                Math.cos(angulo) * velocidad,
                azar(4, 8.5),
                Math.sin(angulo) * velocidad,
                azar(1.6, 2.9),
            );
        }
        this.fountainOn = true;
        this.animador.animar(this.luces, { velocidad: 1.6, duration: 1500 });
        this.animador.animar(this.cam, {
            y: 3.6,
            z: 11.5,
            ly: 3.6,
            duration: 1700,
            ease: 'inOutCubic',
        });

        // Un número largo va en grupos de 3 y se achica hasta entrar en el 90 % del ancho
        this.numero.textContent =
            agruparCifras(carton).join(ESPACIO_ENTRE_GRUPOS);
        this.numero.style.fontSize = '';
        const anchoMaximo = this.raiz.clientWidth * 0.9;
        if (this.numero.offsetWidth > anchoMaximo)
            this.numero.style.fontSize = `${(24 * anchoMaximo) / this.numero.offsetWidth}cqh`;
        const desde = new THREE.Vector3(0, 1.9, 0).project(this.camera);
        const alto = this.raiz.clientHeight;
        const desplazamiento = (1 - (desde.y + 1) / 2) * alto - 0.38 * alto;
        this.animador.animar(this.numero, {
            translateY: { from: desplazamiento, to: 0 },
            scale: { from: 0.15, to: 1 },
            opacity: { from: 0, to: 1 },
            duration: 1300,
            ease: 'outExpo',
        });
        void this.animador.esperar(1300).then(() => {
            if (!this.renderer) return;
            this.animador.animar(this.beamMat, {
                opacity: 0.22,
                duration: 1400,
                ease: 'inOutQuad',
            });
            this.animador.animar(this.rayMat, {
                opacity: 0.28,
                duration: 1400,
                ease: 'inOutQuad',
            });
        });
        await this.animador.esperar(1500);
    }

    /** Equipo lento: resolución 1:1, sin sombras, sin luces de fondo y la mitad de los copos. */
    aliviar(): void {
        if (!this.renderer) return;

        this.renderer.setPixelRatio(1);
        this.renderer.shadowMap.enabled = false;
        this.key.castShadow = false;
        recompilar(this.scene);
        this.bokeh.visible = false;
        this.snow.geometry.setDrawRange(0, Math.floor(this.snowCount / 2));
        this.redimensionar();
    }

    desmontar(): void {
        cancelAnimationFrame(this.cuadro);
        this.observador?.disconnect();
        this.animador.detener();
        Sound.fade(this.bus, 100);
        this.bus = null;
        liberar(this.scene, this.renderer);
        this.renderer = null;
        this.raiz.replaceChildren();
    }

    /** Pinos de fondo con guirnaldas de luces, esferas, nieve y estrella. */
    private armarPinos(): void {
        const pisos = [
            { c: 0.7, r: 0.9 },
            { c: 1.3, r: 0.68 },
            { c: 1.9, r: 0.46 },
        ];
        const radioEn = (y: number) =>
            Math.max(
                0,
                ...pisos.map((piso) =>
                    y >= piso.c - 0.6 && y <= piso.c + 0.6
                        ? (piso.r * (piso.c + 0.6 - y)) / 1.2
                        : 0,
                ),
            );
        const verdes = [0x0f4a2e, 0x135a36, 0x0c3f27];
        const nieve = new THREE.MeshStandardMaterial({
            color: 0xf4f7ff,
            roughness: 0.95,
            flatShading: true,
        });
        const esferas = [0xd81e3a, 0xf3c24f, 0x2f7bff, 0xe8edf5, 0xd81e3a].map(
            (color) =>
                new THREE.MeshStandardMaterial({
                    color,
                    metalness: 0.65,
                    roughness: 0.22,
                    emissive: color,
                    emissiveIntensity: 0.15,
                }),
        );
        const esfera = new THREE.SphereGeometry(1, 16, 12);
        const forma = new THREE.Shape();
        for (let i = 0; i < 10; i++) {
            const r = i % 2 ? 0.075 : 0.19;
            const a = Math.PI / 2 + (i * Math.PI) / 5;
            if (i === 0) forma.moveTo(Math.cos(a) * r, Math.sin(a) * r);
            else forma.lineTo(Math.cos(a) * r, Math.sin(a) * r);
        }
        const estrella = new THREE.ExtrudeGeometry(forma, {
            depth: 0.05,
            bevelEnabled: true,
            bevelThickness: 0.015,
            bevelSize: 0.012,
            bevelSegments: 1,
        });
        estrella.center();
        const dorado = new THREE.MeshStandardMaterial({
            color: 0xffd34d,
            metalness: 0.6,
            roughness: 0.3,
            emissive: 0xffb000,
            emissiveIntensity: 1.1,
        });
        const coloresDeLuces = [
            [1, 0.25, 0.25],
            [1, 0.8, 0.3],
            [0.35, 1, 0.5],
            [0.4, 0.65, 1],
            [1, 0.95, 0.8],
        ];
        const punto = radialTex();

        (
            [
                [-4.6, -2.5, 1.2],
                [-6.4, -4.5, 1.6],
                [4.8, -3, 1.4],
                [6.6, -5, 1.8],
                [-3.2, -6, 1.1],
                [3.4, -6.5, 1.2],
            ] as const
        ).forEach(([x, z, escala], indice) => {
            const pino = new THREE.Group();
            const verde = new THREE.MeshStandardMaterial({
                color: verdes[indice % verdes.length],
                roughness: 0.9,
                flatShading: true,
            });
            pisos.forEach((piso) => {
                const cono = new THREE.Mesh(
                    new THREE.ConeGeometry(piso.r, 1.2, 10),
                    verde,
                );
                cono.position.y = piso.c;
                cono.castShadow = true;
                pino.add(cono);
            });
            const sobreElPino = (
                y: number,
                angulo: number,
                separacion: number,
            ) => {
                const r = radioEn(y) + separacion;
                return new THREE.Vector3(
                    Math.cos(angulo) * r,
                    y,
                    Math.sin(angulo) * r,
                );
            };
            for (let i = 0; i < 14; i++) {
                const copo = new THREE.Mesh(esfera, nieve);
                copo.position.copy(
                    sobreElPino(azar(0.2, 2.2), azar(0, Math.PI * 2), 0.01),
                );
                copo.scale.set(azar(0.09, 0.15), 0.035, azar(0.09, 0.15));
                pino.add(copo);
            }
            for (let i = 0; i < 13; i++) {
                const bola = new THREE.Mesh(
                    esfera,
                    esferas[i % esferas.length],
                );
                bola.position.copy(
                    sobreElPino(azar(0.25, 2.15), azar(0, Math.PI * 2), 0.05),
                );
                bola.scale.setScalar(azar(0.06, 0.085));
                pino.add(bola);
            }
            const punta = new THREE.Mesh(estrella, dorado);
            punta.position.y = 2.62;
            pino.add(punta);
            this.treeStars.push(punta);

            const cantidad = 46;
            const base = new Float32Array(cantidad * 3);
            const fase = Float32Array.from({ length: cantidad }, () =>
                azar(0, Math.PI * 2),
            );
            const vueltas = 3.2 + azar(-0.3, 0.3);
            const luces = makePoints(
                cantidad,
                new THREE.PointsMaterial({
                    map: punto,
                    size: 0.28,
                    vertexColors: true,
                    transparent: true,
                    depthWrite: false,
                    blending: THREE.AdditiveBlending,
                }),
                (i, v) => {
                    const u = i / (cantidad - 1);
                    v.copy(
                        sobreElPino(
                            0.18 + u * 2.2,
                            u * Math.PI * 2 * vueltas + indice,
                            0.045,
                        ),
                    );
                    base.set(coloresDeLuces[i % coloresDeLuces.length], i * 3);
                },
            );
            pino.add(luces);
            pino.add(
                makePoints(
                    1,
                    new THREE.PointsMaterial({
                        map: punto,
                        size: 0.9,
                        color: 0xffc94d,
                        transparent: true,
                        opacity: 0.55,
                        depthWrite: false,
                        blending: THREE.AdditiveBlending,
                    }),
                    (_, v) => v.set(0, 2.62, 0),
                ),
            );
            this.treeLights.push({
                points: luces,
                base,
                phase: fase,
                count: cantidad,
            });
            pino.position.set(x, 0, z);
            pino.scale.setScalar(escala);
            pino.rotation.y = azar(0, Math.PI * 2);
            // La estrella mira siempre a cámara, aunque el pino esté girado
            punta.userData.base = -pino.rotation.y;
            this.scene.add(pino);
        });
    }

    /** La caja: `pivot` para saltos y aplastamientos, `gift` para el giro y el temblor. */
    private armarCaja(): void {
        this.pivot = new THREE.Group();
        this.scene.add(this.pivot);
        this.gift = new THREE.Group();
        this.gift.rotation.y = 0.6;
        this.pivot.add(this.gift);
        const papel = new THREE.MeshPhysicalMaterial({
            map: papelDeRegalo(),
            roughness: 0.45,
            clearcoat: 0.5,
            clearcoatRoughness: 0.35,
        });
        const oro = new THREE.MeshStandardMaterial({
            color: 0xf3c24f,
            metalness: 0.85,
            roughness: 0.28,
            emissive: 0x3a2500,
            emissiveIntensity: 0.5,
        });
        const malla = (
            geometria: THREE.BufferGeometry,
            material: THREE.Material,
            padre: THREE.Object3D,
            x = 0,
            y = 0,
            z = 0,
        ) => {
            const m = new THREE.Mesh(geometria, material);
            m.position.set(x, y, z);
            m.castShadow = true;
            m.receiveShadow = true;
            padre.add(m);
            return m;
        };
        malla(
            new RoundedBoxGeometry(2, 1.6, 2, 4, 0.06),
            papel,
            this.gift,
            0,
            0.8,
            0,
        );
        malla(
            new THREE.BoxGeometry(0.34, 1.61, 2.02),
            oro,
            this.gift,
            0,
            0.8,
            0,
        );
        malla(
            new THREE.BoxGeometry(2.02, 1.61, 0.34),
            oro,
            this.gift,
            0,
            0.8,
            0,
        );
        this.lid = new THREE.Group();
        this.lid.position.y = 1.6;
        this.gift.add(this.lid);
        malla(
            new RoundedBoxGeometry(2.18, 0.42, 2.18, 4, 0.06),
            papel,
            this.lid,
            0,
            0.21,
            0,
        );
        malla(
            new THREE.BoxGeometry(0.36, 0.43, 2.2),
            oro,
            this.lid,
            0,
            0.21,
            0,
        );
        malla(
            new THREE.BoxGeometry(2.2, 0.43, 0.36),
            oro,
            this.lid,
            0,
            0.21,
            0,
        );
        const lazo = new THREE.TorusGeometry(0.34, 0.09, 16, 48);
        for (const lado of [-1, 1]) {
            const a = malla(lazo, oro, this.lid, lado * 0.34, 0.62, 0);
            a.scale.set(1, 0.62, 0.6);
            a.rotation.z = lado * 0.45;
            const b = malla(lazo, oro, this.lid, 0, 0.6, lado * 0.34);
            b.scale.set(1, 0.62, 0.6);
            b.rotation.set(0, Math.PI / 2, -lado * 0.45);
        }
        malla(new THREE.SphereGeometry(0.15, 24, 16), oro, this.lid, 0, 0.5, 0);

        this.seam = new THREE.Mesh(
            new THREE.BoxGeometry(2.06, 0.06, 2.06),
            new THREE.MeshBasicMaterial({
                color: 0xffe2a0,
                transparent: true,
                opacity: 0,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        this.seam.position.y = 1.6;
        this.gift.add(this.seam);
        this.inner = new THREE.PointLight(0xffc96b, 0, 9, 1.4);
        this.inner.position.set(0, 2.1, 0);
        this.gift.add(this.inner);
    }

    /** Haz y rayos de luz, nieve, luces de fondo y chispas. */
    private armarLuzYParticulas(): void {
        this.rayMat = new THREE.MeshBasicMaterial({
            map: verticalFade(64, 256, 0.35),
            color: 0xffe3a3,
            transparent: true,
            opacity: 0,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
            side: THREE.DoubleSide,
        });
        const rayo = new THREE.PlaneGeometry(0.4, 7);
        rayo.translate(0, 3.5, 0);
        this.rays = new THREE.Group();
        this.rays.position.y = 1.62;
        this.rays.scale.y = 0.001;
        this.pivot.add(this.rays);
        for (let i = 0; i < 14; i++) {
            const malla = new THREE.Mesh(rayo, this.rayMat);
            malla.rotation.set(0, (i / 14) * Math.PI, azar(-0.55, 0.55));
            malla.scale.x = azar(0.6, 1.4);
            this.rays.add(malla);
        }
        const haz = new THREE.CylinderGeometry(0.75, 1.0, 10, 40, 1, true);
        haz.translate(0, 5, 0);
        this.beamMat = new THREE.MeshBasicMaterial({
            map: verticalFade(8, 256, 0.4),
            color: 0xfff0c8,
            transparent: true,
            opacity: 0,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
            side: THREE.DoubleSide,
        });
        this.beam = new THREE.Mesh(haz, this.beamMat);
        this.beam.position.y = 1.6;
        this.beam.scale.set(0.2, 1, 0.2);
        this.pivot.add(this.beam);

        const punto = radialTex();
        this.snow = makePoints(
            this.snowCount,
            new THREE.PointsMaterial({
                map: punto,
                size: 0.16,
                transparent: true,
                depthWrite: false,
                opacity: 0.95,
            }),
            (_, v) => v.set(azar(-9, 9), azar(-0.5, 9), azar(-7, 4)),
        );
        this.snowSpeed = Float32Array.from({ length: this.snowCount }, () =>
            azar(0.35, 0.9),
        );
        this.snowPhase = Float32Array.from({ length: this.snowCount }, () =>
            azar(0, 6.28),
        );
        this.scene.add(this.snow);

        const coloresBokeh = [
            [1, 0.78, 0.4],
            [1, 0.35, 0.35],
            [0.45, 1, 0.6],
            [0.6, 0.75, 1],
        ];
        this.bokeh = makePoints(
            36,
            new THREE.PointsMaterial({
                map: punto,
                size: 1.8,
                vertexColors: true,
                transparent: true,
                opacity: 0.4,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            }),
            (_, v) => v.set(azar(-15, 15), azar(0.5, 9), azar(-14, -8)),
        );
        this.bokehBase = Array.from(
            { length: 36 },
            (_, i) => coloresBokeh[i % coloresBokeh.length],
        );
        this.bokehPhase = Array.from({ length: 36 }, () => azar(0, 6.28));
        this.scene.add(this.bokeh);

        const chispa = sparkTex();
        this.burst = new Sparks(170, chispa, 0.32);
        this.fountain = new Sparks(140, chispa, 0.22);
        this.scene.add(this.burst.points, this.fountain.points);
    }

    private redimensionar(): void {
        const w = this.raiz.clientWidth;
        const h = this.raiz.clientHeight;
        if (!w || !h || !this.renderer) return;

        this.renderer.setSize(w, h, false);
        this.camera.aspect = w / h;
        this.camera.updateProjectionMatrix();
    }

    private dibujarCuadro(): void {
        if (!this.renderer) return;

        const ahora = performance.now();
        const dt = Math.min(0.05, (ahora - this.last) / 1000);
        this.last = ahora;
        const t = ahora / 1000;
        if (this.idle) {
            this.gift.rotation.y += dt * 0.35;
            this.gift.position.y = Math.sin(t * 1.6) * 0.05;
        }
        const temblor = this.state.shake;
        this.gift.position.x = (Math.random() - 0.5) * 0.14 * temblor;
        this.gift.rotation.z = (Math.random() - 0.5) * 0.09 * temblor;
        if (!this.opened) {
            this.lid.rotation.x = (Math.random() - 0.5) * 0.12 * temblor;
            this.lid.position.y = 1.6 + Math.random() * 0.07 * temblor;
        }
        this.seam.material.opacity =
            this.state.glow * (0.7 + Math.random() * 0.3);
        this.inner.intensity = this.state.light * (0.85 + Math.random() * 0.15);
        this.rays.rotation.y += dt * 0.35;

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
        const colores = this.bokeh.geometry.attributes.color
            .array as Float32Array;
        for (let i = 0; i < 36; i++) {
            const k = 0.55 + 0.45 * Math.sin(t * 0.8 + this.bokehPhase[i]);
            for (let c = 0; c < 3; c++)
                colores[i * 3 + c] = this.bokehBase[i][c] * k;
        }
        this.bokeh.geometry.attributes.color.needsUpdate = true;

        this.lightClock += dt * this.luces.velocidad;
        for (const luces of this.treeLights) {
            const color = luces.points.geometry.attributes.color
                .array as Float32Array;
            for (let i = 0; i < luces.count; i++) {
                const k =
                    0.45 +
                    0.75 *
                        Math.max(
                            0,
                            Math.sin(this.lightClock * 2.2 + luces.phase[i]),
                        );
                for (let c = 0; c < 3; c++)
                    color[i * 3 + c] = luces.base[i * 3 + c] * k;
            }
            luces.points.geometry.attributes.color.needsUpdate = true;
        }
        this.treeStars.forEach((estrella, i) => {
            estrella.rotation.y =
                (estrella.userData.base as number) +
                Math.sin(t * 0.9 + i) * 0.35;
        });
        if (this.fountainOn) {
            this.fountain.spawn(
                this.fi,
                azar(-0.7, 0.7),
                1.65,
                azar(-0.7, 0.7),
                azar(-0.3, 0.3),
                azar(1.4, 2.8),
                azar(-0.3, 0.3),
                azar(1.4, 2.4),
            );
            this.fi = (this.fi + 1) % this.fountain.n;
        }
        this.burst.update(dt, 5.5);
        this.fountain.update(dt, 0.3);

        this.camera.position.set(0, this.cam.y, this.cam.z);
        this.camera.lookAt(0, this.cam.ly, 0);
        this.renderer.render(this.scene, this.camera);
    }
}

export default function crearRegalo(): Escena {
    return new Regalo();
}
