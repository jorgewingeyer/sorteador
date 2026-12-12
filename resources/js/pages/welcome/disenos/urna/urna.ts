import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import type { Escena } from '../escena';
import { Escena3D } from '../escena3d';
import { renglonesDelNumero } from '../numeros';
import {
    Sound,
    fanfare,
    glock,
    noiseHit,
    noiseLoop,
    sfx,
    whoosh,
} from '../sonido';
import {
    DOWN,
    Sparks,
    UP,
    bezier,
    canvasTex,
    dummy,
    fadeTex,
    glassPair,
    metal,
    radialTex,
    rimMaterial,
    softSparkTex,
} from '../tres';
import {
    drawEmblem,
    foldedPaperGeometry,
    ledFrame,
    radialAlpha,
    ringGlowTex,
    studioEnvironment,
} from './formas';
import { armarTicket, type Ticket } from './ticket';

type Color = readonly [number, number, number];

const azar = (min: number, max: number) => min + Math.random() * (max - min);
const limitar = (v: number, a: number, b: number) =>
    Math.min(b, Math.max(a, v));

const PAPEL = [
    '#e9d8ff',
    '#ffd3ec',
    '#cfe8ff',
    '#ffffff',
    '#d4ffec',
    '#fff0c8',
];
const HOLOGRAFICO = ['#ffe6a8', '#f4f0ff', '#ffc9e8', '#dccbff', '#c4f3ff'];
const LUCES_DE_FONDO = ['#ff7be5', '#b98aff', '#6fe3ff', '#ffd1f3', '#8f6bff'];
const COLORES_CHISPA: readonly Color[] = [
    [1, 0.55, 1],
    [0.78, 0.62, 1],
    [1, 1, 1],
    [0.55, 0.92, 1],
    [1, 0.85, 0.5],
];
/** Medidas del cristal: ancho, alto y altura de su piso. */
const U = { w: 2.4, h: 2.2, y0: 0.84 };
const PAPELES = 92;
const HOLOGRAFICOS = 26;
const COMUNES = PAPELES - HOLOGRAFICOS;

interface Led {
    mat: THREE.MeshBasicMaterial;
    level: number;
    index: number;
}

interface Reflector {
    spot: THREE.SpotLight;
    cone: THREE.Mesh;
    tx: number;
    phase: number;
    clock: number;
}

interface LuzDeFondo {
    sprite: THREE.Sprite;
    base: THREE.Vector3;
    opacity: number;
    phase: number;
    speed: number;
}

/**
 * Urna de sorteo: un cristal tornasolado sobre un podio laqueado, con papelitos sin número que
 * el aire levanta durante la cuenta. Con el resultado sube el papel ganador por la ranura, vuela
 * hacia el público y se despliega con el número.
 */
class Urna extends Escena3D {
    private urna!: THREE.Group;
    private leds: Led[] = [];
    private reflectores: Reflector[] = [];
    private velocidadReflectores = 1;
    private lucesDeFondo: LuzDeFondo[] = [];
    private readonly refuerzoFondo = { v: 1 };
    private halo!: THREE.Sprite;
    private brilloDelPiso!: THREE.Mesh<
        THREE.PlaneGeometry,
        THREE.MeshBasicMaterial
    >;
    private brilloRanura!: THREE.Mesh<
        THREE.PlaneGeometry,
        THREE.MeshBasicMaterial
    >;
    private readonly nivelRanura = { v: 0.3 };
    private alturaRanura = 0;
    private interior!: THREE.PointLight;
    private readonly nivelInterior = { v: 8 };
    private readonly vaiven = { a: 0.3 };
    private haz!: THREE.Mesh<THREE.CylinderGeometry, THREE.MeshBasicMaterial>;
    private readonly limites = { x: U.w / 2 - 0.17, y0: U.y0 + 0.02, y1: 0 };
    private comunes!: THREE.InstancedMesh;
    private holograficos!: THREE.InstancedMesh;
    private readonly p = new Float32Array(PAPELES * 3);
    private readonly v = new Float32Array(PAPELES * 3);
    private readonly r = new Float32Array(PAPELES * 3);
    private readonly giro = new Float32Array(PAPELES * 3);
    private readonly despegue = Float32Array.from({ length: PAPELES }, () =>
        azar(0, 0.14),
    );
    private readonly frecuencia = Float32Array.from({ length: PAPELES }, () =>
        azar(1.2, 3.2),
    );
    private readonly fase = Float32Array.from({ length: PAPELES }, () =>
        azar(0, 6.28),
    );
    private chispas!: Sparks;
    private texturaAro!: THREE.Texture;
    private texturaPunto!: THREE.Texture;
    private readonly aire = { level: 0.12 };
    private velocidadLeds = 0.6;
    private relojLeds = 0;
    private ticket: Ticket | null = null;

    constructor() {
        super({
            fov: 34,
            exposicion: 1.05,
            resplandor: null,
            opaco: false,
            sombras: true,
            entorno: false,
        });
    }

    cuenta(valor: number): void {
        this.sorteando = true;
        this.ruido ??= noiseLoop({ freq: 600, q: 0.5 });
        if (valor > 0) {
            const k = 3 - valor;
            this.animador.animar(this.aire, {
                level: [0.4, 0.62, 0.85][k],
                duration: 400,
                ease: 'outQuad',
            });
            this.animador.animar(this.vaiven, {
                a: [0.16, 0.06, 0][k],
                duration: 600,
                ease: 'outQuad',
            });
            this.animador.animar(this.leds[k], {
                level: [
                    { to: 2.2, duration: 120 },
                    { to: 1.15, duration: 500 },
                ],
            });
            this.animador.animar(this.nivelRanura, {
                v: 0.4 + k * 0.2,
                duration: 300,
            });
            this.animador.animar(this.nivelInterior, {
                v: 10 + k * 4,
                duration: 400,
            });
            this.animador.animar(this.refuerzoFondo, {
                v: 1.3 + k * 0.25,
                duration: 400,
            });
            this.velocidadLeds = 1 + k * 0.6;
            this.velocidadReflectores = 1 + k * 0.4;
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            sfx((t) => {
                glock([659.25, 783.99, 987.77][k], t, 0.18, this.bus);
                whoosh(t, 0.5, 300, 1200 + k * 600, 0.05, this.bus);
            });
            return;
        }

        // ¡YA!: el aire levanta todos los papeles y se encienden todas las luces
        this.animador.animar(this.aire, { level: 1.15, duration: 300 });
        this.leds.forEach((led, i) =>
            this.animador.animar(led, {
                level: [
                    { to: 2.6, duration: 120 },
                    { to: 1.3, duration: 600 },
                ],
                delay: i * 50,
            }),
        );
        this.animador.animar(this.nivelRanura, { v: 1, duration: 200 });
        this.animador.animar(this.nivelInterior, { v: 24, duration: 300 });
        this.animador.animar(this.refuerzoFondo, { v: 2, duration: 300 });
        this.velocidadLeds = 4.5;
        this.velocidadReflectores = 2.6;
        sfx((t) => {
            whoosh(t, 0.9, 250, 4000, 0.14);
            glock(1318.5, t, 0.16);
        });
    }

    async revelar(carton: string): Promise<void> {
        Sound.fade(this.bus, 200);
        await this.tipografiaLista();
        if (!this.renderer) return;

        const renglones = renglonesDelNumero(carton, 3);
        const ticket = armarTicket(renglones);
        this.ticket = ticket;
        const distancia = 5.6;
        const vista = this.tamanoVisible(distancia);
        const destino = this.puntoEnPantalla(0, 0, distancia);
        const escala = Math.min(
            ((renglones.length > 1 ? 0.76 : 0.52) * vista.w) / ticket.w,
            (0.43 * vista.h) / ticket.h,
        );
        const escalaInicial = 0.34 / ticket.w;
        const papel = ticket.group;
        papel.scale.setScalar(escalaInicial);
        papel.position.set(
            azar(-0.3, 0.3),
            this.limites.y0 + 1.5,
            azar(-0.2, 0.2),
        );
        papel.rotation.set(-1.2, azar(-1, 1), 0);
        this.scene.add(papel);

        // El papel sale por la ranura, con un haz de luz
        this.animador.animar(this.aire, {
            level: 0.3,
            duration: 1200,
            ease: 'outQuad',
        });
        this.animador.animar(this.nivelInterior, { v: 8, duration: 1200 });
        this.animador.animar(this.vaiven, { a: 0, duration: 300 });
        this.animador.animar(this.nivelRanura, {
            v: [
                { to: 1.6, duration: 150 },
                { to: 0.45, duration: 900 },
            ],
        });
        this.animador.animar(this.haz.material, {
            opacity: [
                { to: 0.5, duration: 200 },
                { to: 0, duration: 900 },
            ],
        });
        this.haz.scale.set(0.5, 1, 0.5);
        this.animador.animar(this.haz.scale, {
            x: 1.4,
            z: 1.4,
            duration: 1100,
            ease: 'outQuad',
        });
        this.velocidadLeds = 1.4;
        this.velocidadReflectores = 1.2;
        sfx((t) => whoosh(t, 0.5, 800, 3000, 0.08));
        await this.animador.jugar(papel.position, {
            x: 0,
            y: this.alturaRanura,
            z: 0,
            duration: 480,
            ease: 'inQuad',
        });
        if (!this.renderer) return;

        // Se calma el viento y el papel vuela hacia el público dando una vuelta
        this.ruido?.stop();
        this.ruido = null;
        const desde = papel.position.clone();
        const control = desde
            .clone()
            .add(new THREE.Vector3(0, 1.4, 0))
            .lerp(destino, 0.25);
        const q0 = papel.quaternion.clone();
        const q1 = this.camera.quaternion.clone();
        const vuelta = new THREE.Quaternion();
        const vuelo = { k: 0 };
        sfx((t) => whoosh(t, 0.9, 400, 2500, 0.1));
        await this.animador.jugar(vuelo, {
            k: 1,
            duration: 950,
            ease: 'inOutCubic',
            onUpdate: () => {
                const k = vuelo.k;
                bezier(papel.position, desde, control, destino, k);
                papel.scale.setScalar(
                    escalaInicial + (escala - escalaInicial) * k,
                );
                papel.quaternion.slerpQuaternions(q0, q1, k);
                vuelta.setFromAxisAngle(UP, (1 - k) * Math.PI * 2);
                papel.quaternion.multiply(vuelta);
            },
        });
        if (!this.renderer) return;

        // Se despliega con el número, con un aro de luz y chispas
        const atras = new THREE.Vector3(0, 0, -1).applyQuaternion(
            this.camera.quaternion,
        );
        const ancho = ticket.w * escala;
        const halo = new THREE.Sprite(
            new THREE.SpriteMaterial({
                map: this.texturaPunto,
                color: 0xb877ff,
                transparent: true,
                opacity: 0,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        halo.position.copy(destino).addScaledVector(atras, 0.4);
        halo.scale.set(ancho * 1.7, ticket.h * escala * 2.6, 1);
        this.scene.add(halo);
        this.animador.animar(halo.material, { opacity: 0.45, duration: 500 });
        const aro = new THREE.Sprite(
            new THREE.SpriteMaterial({
                map: this.texturaAro,
                color: 0xf0c4ff,
                transparent: true,
                opacity: 0.9,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        aro.position.copy(destino).addScaledVector(atras, 0.3);
        aro.scale.setScalar(ancho * 0.5);
        this.scene.add(aro);
        this.animador.animar(aro.scale, {
            x: ancho * 2.2,
            y: ancho * 2.2,
            duration: 900,
            ease: 'outCubic',
        });
        this.animador.animar(aro.material, {
            opacity: 0,
            duration: 900,
            ease: 'inQuad',
            onComplete: () => {
                this.scene.remove(aro);
                aro.material.dispose();
            },
        });
        sfx((t) => {
            noiseHit(t, { freq: 2200, q: 1, vol: 0.2, decay: 0.12 });
            fanfare(t + 0.15, 523.25);
        });
        this.chispas.emit(destino.clone().addScaledVector(atras, 0.3), 240, {
            speed: 3.2,
            life: [0.9, 1.8],
            colors: COLORES_CHISPA,
            lift: 1.2,
        });
        await this.animador.jugar(ticket.top.rotation, {
            x: 0,
            duration: 700,
            ease: 'outBack(1.3)',
        });
        ticket.rest.copy(papel.position);
        ticket.glow = halo;
        ticket.glowRest.copy(halo.position);
        ticket.presented = true;
        this.sorteando = false;
        await this.animador.esperar(150);
    }

    protected armar(): void {
        const scene = this.scene;
        Object.assign(this.cam, { y: 3.8, z: 11.1, ly: 2.4 });
        scene.environment = studioEnvironment(
            this.renderer as THREE.WebGLRenderer,
        );
        scene.add(new THREE.HemisphereLight(0xe8d6ff, 0x1a0830, 0.5));
        const principal = new THREE.SpotLight(0xfff4ff, 3.2, 0, 0.5, 0.7, 0);
        principal.position.set(2, 10, 6.5);
        principal.target.position.set(0, 1.8, 0);
        principal.castShadow = true;
        principal.shadow.mapSize.set(1024, 1024);
        principal.shadow.bias = -0.0004;
        principal.shadow.normalBias = 0.02;
        scene.add(principal, principal.target);
        // Contraluces de color: dibujan el borde del metal y del cristal
        const contraluzIzquierda = new THREE.DirectionalLight(0xff8fe6, 1.2);
        contraluzIzquierda.position.set(-6, 4, -5);
        const contraluzDerecha = new THREE.DirectionalLight(0x7fe6ff, 1.2);
        contraluzDerecha.position.set(6, 4, -5);
        scene.add(contraluzIzquierda, contraluzDerecha);

        const texturaHaz = fadeTex();
        this.armarReflectores(texturaHaz);
        this.texturaPunto = radialTex();
        this.armarFondo();
        this.armarPodio();
        this.armarUrna(texturaHaz);
        this.armarPapeles();

        this.chispas = new Sparks(260, softSparkTex(), 0.16);
        scene.add(this.chispas.points);
        this.texturaAro = ringGlowTex(0.42, 0.62);
    }

    protected actualizar(dt: number, t: number): void {
        this.moverPapeles(dt, t);

        // La urna gira apenas para mostrar el cristal
        this.urna.rotation.y = this.vaiven.a * Math.sin(t * 0.45);

        // Luces: van del rosa al celeste pasando por el violeta
        this.relojLeds += dt * this.velocidadLeds;
        for (const led of this.leds) {
            const tono =
                0.52 +
                0.34 * (0.5 + 0.5 * Math.sin(this.relojLeds + led.index * 1.3));
            led.mat.color
                .setHSL(tono, 0.95, 0.42 + 0.22 * Math.min(led.level, 1))
                .multiplyScalar(0.45 + led.level);
        }
        this.brilloDelPiso.material.color.copy(this.leds[0].mat.color);
        this.brilloDelPiso.material.opacity =
            0.18 + 0.22 * Math.min(this.leds[0].level, 1.6);
        this.brilloRanura.material.opacity =
            this.nivelRanura.v * (0.85 + 0.15 * Math.sin(t * 6));
        this.interior.intensity = this.nivelInterior.v;
        this.halo.material.opacity =
            0.24 + 0.08 * Math.sin(t * 0.8) + 0.05 * (this.refuerzoFondo.v - 1);
        for (const luz of this.lucesDeFondo) {
            luz.sprite.position.x =
                luz.base.x + Math.sin(t * luz.speed + luz.phase) * 0.6;
            luz.sprite.position.y =
                luz.base.y + Math.cos(t * luz.speed * 0.8 + luz.phase) * 0.4;
            luz.sprite.material.opacity = Math.min(
                0.6,
                luz.opacity *
                    this.refuerzoFondo.v *
                    (0.75 + 0.25 * Math.sin(t * 1.1 + luz.phase)),
            );
        }

        // Reflectores
        const direccion = new THREE.Vector3();
        for (const reflector of this.reflectores) {
            reflector.clock += dt * this.velocidadReflectores;
            const tx =
                reflector.tx +
                Math.sin(reflector.clock * 0.7 + reflector.phase) * 1.4;
            const tz = Math.sin(reflector.clock * 0.53 + reflector.phase) * 1.0;
            reflector.spot.target.position.set(tx, 1.2, tz);
            direccion.set(tx, 1.2, tz).sub(reflector.spot.position).normalize();
            reflector.cone.quaternion.setFromUnitVectors(DOWN, direccion);
        }

        // Sonido del viento y los papeles
        const A = this.aire.level;
        this.ruido?.set(0.02 + A * 0.14, 400 + A * 1500);
        if (A > 0.25 && Math.random() < A * dt * 28 && this.puedeGolpear())
            sfx((at) =>
                noiseHit(at, {
                    freq: azar(3000, 7000),
                    q: 1.5,
                    vol: 0.02 + 0.03 * A,
                    decay: 0.06,
                    dest: this.bus,
                }),
            );

        const ticket = this.ticket;
        if (ticket?.presented && ticket.glow) {
            const flote = Math.sin(t * 1.4) * 0.03;
            ticket.group.position.y = ticket.rest.y + flote;
            ticket.glow.position.y = ticket.glowRest.y + flote;
            ticket.glow.material.opacity = 0.42 + 0.08 * Math.sin(t * 2);
        }
        this.chispas.update(dt, 2.2);
    }

    /** Modo liviano: sin luces desenfocadas ni haces de los reflectores. */
    protected aliviarEscena(): void {
        for (const luz of this.lucesDeFondo) luz.sprite.visible = false;
        for (const reflector of this.reflectores)
            reflector.cone.visible = false;
    }

    /** Reflectores de colores con un haz muy suave. */
    private armarReflectores(texturaHaz: THREE.Texture): void {
        const datos: [string, number, number][] = [
            ['#ff5fd2', -6, -1.3],
            ['#5fe1ff', 6, 1.3],
        ];
        this.reflectores = datos.map(([color, x, tx]) => {
            const spot = new THREE.SpotLight(color, 2.2, 0, 0.36, 0.6, 0);
            spot.position.set(x, 9.5, 1.5);
            spot.target.position.set(tx, 1.2, 0);
            this.scene.add(spot, spot.target);
            const geometria = new THREE.ConeGeometry(2.0, 11, 40, 1, true);
            geometria.translate(0, -5.5, 0);
            const cone = new THREE.Mesh(
                geometria,
                new THREE.MeshBasicMaterial({
                    color,
                    map: texturaHaz,
                    transparent: true,
                    opacity: 0.07,
                    blending: THREE.AdditiveBlending,
                    depthWrite: false,
                    side: THREE.DoubleSide,
                }),
            );
            cone.position.copy(spot.position);
            this.scene.add(cone);

            return { spot, cone, tx, phase: azar(0, 6.28), clock: 0 };
        });
    }

    /** Luces desenfocadas del fondo, un halo detrás de la urna y el piso brillante. */
    private armarFondo(): void {
        const scene = this.scene;
        for (let i = 0; i < 22; i++) {
            const material = new THREE.SpriteMaterial({
                map: this.texturaPunto,
                color: LUCES_DE_FONDO[i % LUCES_DE_FONDO.length],
                transparent: true,
                opacity: azar(0.06, 0.16),
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            });
            const sprite = new THREE.Sprite(material);
            sprite.scale.setScalar(azar(0.35, 1.3));
            sprite.position.set(azar(-15, 15), azar(0.5, 10), azar(-18, -12));
            sprite.renderOrder = -2;
            scene.add(sprite);
            this.lucesDeFondo.push({
                sprite,
                base: sprite.position.clone(),
                opacity: material.opacity,
                phase: azar(0, 6.28),
                speed: azar(0.15, 0.4),
            });
        }
        this.halo = new THREE.Sprite(
            new THREE.SpriteMaterial({
                map: this.texturaPunto,
                color: 0x9a5cff,
                transparent: true,
                opacity: 0.3,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        this.halo.scale.set(8.5, 6.5, 1);
        this.halo.position.set(0, 2.2, -3.2);
        this.halo.renderOrder = -1;
        scene.add(this.halo);

        // Piso brillante: deja ver el reflejo del podio
        const piso = new THREE.Mesh(
            new THREE.CircleGeometry(13, 96),
            new THREE.MeshStandardMaterial({
                color: 0x1c0b38,
                roughness: 0.22,
                metalness: 0.3,
                envMapIntensity: 0.4,
                alphaMap: radialAlpha(0.5),
                transparent: true,
                opacity: 0.88,
            }),
        );
        piso.rotation.x = -Math.PI / 2;
        piso.receiveShadow = true;
        scene.add(piso);
    }

    private led<T extends THREE.Mesh>(malla: T, nivel: number): T {
        this.leds.push({
            mat: malla.material as THREE.MeshBasicMaterial,
            level: nivel,
            index: this.leds.length,
        });

        return malla;
    }

    /** Podio laqueado de dos escalones con anillos de luz, reflejado en el piso. */
    private armarPodio(): void {
        const laca = new THREE.MeshPhysicalMaterial({
            color: 0x2a1150,
            roughness: 0.2,
            metalness: 0.25,
            clearcoat: 1,
            clearcoatRoughness: 0.06,
            envMapIntensity: 0.9,
        });
        const perfil = (
            [
                [0, 0],
                [2.1, 0],
                [2.15, 0.035],
                [2.15, 0.125],
                [2.1, 0.16],
                [1.8, 0.16],
                [1.8, 0.52],
                [1.76, 0.55],
                [0, 0.55],
            ] as const
        ).map(([x, y]) => new THREE.Vector2(x, y));
        const podio = new THREE.Group();
        const cuerpo = new THREE.Mesh(
            new THREE.LatheGeometry(perfil, 128),
            laca,
        );
        cuerpo.castShadow = cuerpo.receiveShadow = true;
        podio.add(cuerpo);
        const anillo = (radio: number, y: number, tubo: number) => {
            const malla = new THREE.Mesh(
                new THREE.TorusGeometry(radio, tubo, 10, 160),
                new THREE.MeshBasicMaterial({
                    color: 0xff7be5,
                    toneMapped: false,
                }),
            );
            malla.rotation.x = Math.PI / 2;
            malla.position.y = y;
            podio.add(this.led(malla, 0.35));
        };
        anillo(2.16, 0.08, 0.02);
        anillo(1.81, 0.34, 0.018);
        anillo(1.78, 0.545, 0.016);
        this.scene.add(podio);
        const reflejo = podio.clone();
        reflejo.scale.y = -1;
        reflejo.traverse((objeto) => {
            objeto.castShadow = false;
        });
        this.scene.add(reflejo);
        this.brilloDelPiso = new THREE.Mesh(
            new THREE.PlaneGeometry(6.4, 6.4),
            new THREE.MeshBasicMaterial({
                map: ringGlowTex(),
                color: 0xff7be5,
                transparent: true,
                opacity: 0.4,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            }),
        );
        this.brilloDelPiso.rotation.x = -Math.PI / 2;
        this.brilloDelPiso.position.y = 0.012;
        this.scene.add(this.brilloDelPiso);
    }

    /** La urna: cristal tornasolado entre una base y una tapa de metal, con líneas de luz. */
    private armarUrna(texturaHaz: THREE.Texture): void {
        const urna = (this.urna = new THREE.Group());
        this.scene.add(urna);
        const plata = metal(0xe2dbf0, 0.2);
        const base = new THREE.Mesh(
            new RoundedBoxGeometry(2.62, 0.26, 2.62, 4, 0.07),
            plata,
        );
        base.position.y = 0.68;
        base.castShadow = base.receiveShadow = true;
        urna.add(base);
        const fondo = new THREE.Mesh(
            new RoundedBoxGeometry(2.44, 0.03, 2.44, 2, 0.012),
            new THREE.MeshStandardMaterial({
                color: 0x3a1a66,
                metalness: 0.5,
                roughness: 0.3,
            }),
        );
        fondo.position.y = U.y0 - 0.015;
        fondo.receiveShadow = true;
        urna.add(fondo);
        const lineaDeLuz = (y: number, nivel: number) => {
            const linea = new THREE.Mesh(
                ledFrame(2.46, 0.22, 0.035, 0.03),
                new THREE.MeshBasicMaterial({
                    color: 0xff7be5,
                    toneMapped: false,
                }),
            );
            linea.position.y = y;
            urna.add(this.led(linea, nivel));
        };
        lineaDeLuz(U.y0 - 0.025, 0.4);
        const formaCristal = new RoundedBoxGeometry(U.w, U.h, U.w, 6, 0.2);
        const cristal = glassPair(formaCristal, {
            color: 0xf6efff,
            opacity: 0.15,
            iridescence: 1,
            iridescenceIOR: 1.35,
            iridescenceThicknessMinimum: 180,
            iridescenceThicknessMaximum: 520,
            envMapIntensity: 2.4,
        });
        cristal.position.y = U.y0 + U.h / 2;
        urna.add(cristal);
        const borde = new THREE.Mesh(
            formaCristal,
            rimMaterial('#f2deff', 0.95, 2.6),
        );
        borde.position.copy(cristal.position);
        borde.renderOrder = 6;
        urna.add(borde);
        // Brillo en las cuatro aristas del cristal
        const materialArista = new THREE.MeshBasicMaterial({
            color: 0xffffff,
            transparent: true,
            opacity: 0.32,
            blending: THREE.AdditiveBlending,
            depthWrite: false,
        });
        const esquina = U.w / 2 - 0.06;
        for (const sx of [-1, 1])
            for (const sz of [-1, 1]) {
                const arista = new THREE.Mesh(
                    new THREE.CylinderGeometry(0.012, 0.012, U.h - 0.3, 8),
                    materialArista,
                );
                arista.position.set(
                    sx * esquina,
                    cristal.position.y,
                    sz * esquina,
                );
                arista.renderOrder = 6;
                urna.add(arista);
            }
        lineaDeLuz(U.y0 + U.h - 0.005, 0.45);
        const tapa = new THREE.Mesh(
            new RoundedBoxGeometry(2.62, 0.22, 2.62, 4, 0.07),
            plata,
        );
        tapa.position.y = U.y0 + U.h + 0.135;
        tapa.castShadow = true;
        urna.add(tapa);
        const arribaDeLaTapa = tapa.position.y + 0.11;
        const ranura = new THREE.Mesh(
            new RoundedBoxGeometry(1.05, 0.02, 0.2, 2, 0.008),
            new THREE.MeshBasicMaterial({ color: 0x0a0214 }),
        );
        ranura.position.y = arribaDeLaTapa + 0.002;
        urna.add(ranura);
        this.brilloRanura = new THREE.Mesh(
            new THREE.PlaneGeometry(0.95, 0.1),
            new THREE.MeshBasicMaterial({
                color: 0xff9ef0,
                transparent: true,
                opacity: 0.3,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
                toneMapped: false,
            }),
        );
        this.brilloRanura.rotation.x = -Math.PI / 2;
        this.brilloRanura.position.y = arribaDeLaTapa + 0.014;
        urna.add(this.brilloRanura);
        this.alturaRanura = arribaDeLaTapa + 0.45;

        // Emblema esmerilado del frente; se redibuja cuando carga la tipografía
        const emblema = canvasTex(512, 512, drawEmblem);
        void this.tipografiaLista().then(() => {
            if (!this.renderer) return;
            drawEmblem(
                (emblema.image as HTMLCanvasElement).getContext(
                    '2d',
                ) as CanvasRenderingContext2D,
                512,
                512,
            );
            emblema.needsUpdate = true;
        });
        const frente = new THREE.Mesh(
            new THREE.PlaneGeometry(1.0, 1.0),
            new THREE.MeshBasicMaterial({
                map: emblema,
                color: 0xf6ecff,
                transparent: true,
                opacity: 0.3,
                depthWrite: false,
            }),
        );
        frente.position.set(0, U.y0 + 1.42, U.w / 2 + 0.004);
        frente.renderOrder = 6;
        urna.add(frente);
        this.interior = new THREE.PointLight(0xe4bcff, 8, 5, 2);
        this.interior.position.set(0, U.y0 + 0.3, 0);
        urna.add(this.interior);

        // Haz de luz que sale de la ranura cuando sube el papel ganador
        const formaHaz = new THREE.CylinderGeometry(
            0.32,
            0.55,
            3.2,
            32,
            1,
            true,
        );
        formaHaz.rotateX(Math.PI);
        this.haz = new THREE.Mesh(
            formaHaz,
            new THREE.MeshBasicMaterial({
                color: 0xf6c8ff,
                map: texturaHaz,
                transparent: true,
                opacity: 0,
                blending: THREE.AdditiveBlending,
                depthWrite: false,
                side: THREE.DoubleSide,
            }),
        );
        this.haz.position.y = arribaDeLaTapa + 1.6;
        this.haz.renderOrder = 7;
        this.scene.add(this.haz);
    }

    /** Papelitos y papeles holográficos: no tienen número. */
    private armarPapeles(): void {
        this.limites.y1 = U.y0 + U.h - 0.14;
        const forma = foldedPaperGeometry(0.34, 0.2, 0.05);
        this.comunes = new THREE.InstancedMesh(
            forma,
            new THREE.MeshStandardMaterial({
                roughness: 0.75,
                side: THREE.DoubleSide,
            }),
            COMUNES,
        );
        this.holograficos = new THREE.InstancedMesh(
            forma,
            new THREE.MeshPhysicalMaterial({
                metalness: 0.55,
                roughness: 0.25,
                iridescence: 1,
                iridescenceIOR: 1.6,
                iridescenceThicknessMinimum: 250,
                iridescenceThicknessMaximum: 800,
                side: THREE.DoubleSide,
                envMapIntensity: 1.4,
            }),
            HOLOGRAFICOS,
        );
        const color = new THREE.Color();
        for (let i = 0; i < COMUNES; i++)
            this.comunes.setColorAt(i, color.set(PAPEL[i % PAPEL.length]));
        for (let i = 0; i < HOLOGRAFICOS; i++)
            this.holograficos.setColorAt(
                i,
                color.set(HOLOGRAFICO[i % HOLOGRAFICO.length]),
            );
        for (const malla of [this.comunes, this.holograficos]) {
            malla.castShadow = true;
            malla.receiveShadow = true;
            this.urna.add(malla);
        }
        const B = this.limites.x;
        for (let i = 0; i < PAPELES; i++) {
            const x = azar(-B, B);
            const z = azar(-B, B);
            this.p.set([x, this.pisoEn(x, z) + this.despegue[i], z], i * 3);
            this.r.set(
                [azar(-0.25, 0.25), azar(0, 6.28), azar(-0.25, 0.25)],
                i * 3,
            );
        }
    }

    /** Los papeles se amontonan en el centro del piso de la urna. */
    private pisoEn(x: number, z: number): number {
        return this.limites.y0 + 0.3 * Math.max(0, 1 - (x * x + z * z) / 2.4);
    }

    /** El aire levanta los papeles desde abajo y los hace girar alrededor del centro. */
    private moverPapeles(dt: number, t: number): void {
        const A = this.aire.level;
        const { x: B, y0, y1 } = this.limites;
        const { p: P, v: V, r: R, giro: W } = this;
        const freno = 1 - Math.min(0.9, 1.6 * dt);
        for (let i = 0; i < PAPELES; i++) {
            const k = i * 3;
            let x = P[k];
            let y = P[k + 1];
            let z = P[k + 2];
            let vx = V[k];
            let vy = V[k + 1];
            let vz = V[k + 2];
            const piso = this.pisoEn(x, z) + this.despegue[i];
            vy -= 5.2 * dt;
            if (A > 0.01) {
                const abajo = limitar(1 - (y - y0) / (y1 - y0), 0, 1);
                const rafaga =
                    0.55 +
                    0.9 *
                        (0.5 +
                            0.5 *
                                Math.sin(
                                    t * this.frecuencia[i] + this.fase[i],
                                ));
                vy += A * 15 * Math.pow(abajo, 0.7) * rafaga * dt;
                const rr = Math.hypot(x, z) + 0.15;
                vx +=
                    (A * 4.5 * (-z / rr) + A * 7 * (Math.random() - 0.5)) * dt;
                vz += (A * 4.5 * (x / rr) + A * 7 * (Math.random() - 0.5)) * dt;
            }
            vx *= freno;
            vy *= freno;
            vz *= freno;
            x += vx * dt;
            y += vy * dt;
            z += vz * dt;
            const apoyado = y <= piso;
            if (apoyado) {
                y = piso;
                if (vy < 0) vy *= -0.15;
                vx *= 0.85;
                vz *= 0.85;
            }
            if (y > y1) {
                y = y1;
                if (vy > 0) vy *= -0.4;
            }
            if (x < -B) {
                x = -B;
                vx = Math.abs(vx) * 0.5;
            } else if (x > B) {
                x = B;
                vx = -Math.abs(vx) * 0.5;
            }
            if (z < -B) {
                z = -B;
                vz = Math.abs(vz) * 0.5;
            } else if (z > B) {
                z = B;
                vz = -Math.abs(vz) * 0.5;
            }
            P[k] = x;
            P[k + 1] = y;
            P[k + 2] = z;
            V[k] = vx;
            V[k + 1] = vy;
            V[k + 2] = vz;
            const rapidez = Math.abs(vx) + Math.abs(vy) + Math.abs(vz);
            for (let c = 0; c < 3; c++) {
                W[k + c] =
                    (W[k + c] + (Math.random() - 0.5) * rapidez * 7 * dt) *
                    freno;
                R[k + c] += W[k + c] * dt;
            }
            if (apoyado) {
                R[k] *= 0.9;
                R[k + 2] *= 0.9;
                W[k] *= 0.7;
                W[k + 2] *= 0.7;
            }
            dummy.position.set(x, y, z);
            dummy.rotation.set(R[k], R[k + 1], R[k + 2]);
            dummy.updateMatrix();
            if (i < COMUNES) this.comunes.setMatrixAt(i, dummy.matrix);
            else this.holograficos.setMatrixAt(i - COMUNES, dummy.matrix);
        }
        this.comunes.instanceMatrix.needsUpdate = true;
        this.holograficos.instanceMatrix.needsUpdate = true;
    }
}

export default function crearUrna(): Escena {
    return new Urna();
}
