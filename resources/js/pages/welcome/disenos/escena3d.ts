import * as THREE from 'three';
import { EffectComposer } from 'three/examples/jsm/postprocessing/EffectComposer.js';
import { OutputPass } from 'three/examples/jsm/postprocessing/OutputPass.js';
import { RenderPass } from 'three/examples/jsm/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/examples/jsm/postprocessing/UnrealBloomPass.js';
import { Animador } from './animador';
import type { Escena, OpcionesEscena } from './escena';
import './escena3d.css';
import { cuadroSeguro } from './falla';
import { densidadDeDibujo } from './rendimiento';
import { Sound, type BucleDeRuido } from './sonido';
import { esperarTipografia } from './tipografia';
import { liberar, recompilar, salaDeReflejos } from './tres';

export interface AjustesEscena3D {
    fov: number;
    exposicion: number;
    /** Fuerza, radio y umbral de `UnrealBloomPass`; `null` sin resplandor. */
    resplandor: [number, number, number] | null;
    /** La escena pinta su fondo; si no, el lienzo es transparente sobre `.e3d-fondo`. */
    opaco: boolean;
    sombras: boolean;
    /** Reflejos con `salaDeReflejos`. Una escena puede poner el suyo en `armar`. */
    entorno: boolean;
}

/**
 * Lo que comparten las escenas 3D de todo el año: renderer, cámara, resplandor, reflejos, bucle de
 * cuadros, modo liviano, aviso de pérdida de la placa de video y liberación de recursos. Cada
 * diseño arma su escena en `armar`, la anima en `actualizar` y hace su show en `cuenta` y `revelar`.
 */
export abstract class Escena3D implements Escena {
    protected readonly scene = new THREE.Scene();
    protected readonly camera: THREE.PerspectiveCamera;
    protected renderer: THREE.WebGLRenderer | null = null;
    protected readonly animador = new Animador();
    /** Altura y distancia de la cámara, y altura a la que mira. */
    protected readonly cam = { y: 3, z: 11, ly: 2 };
    /** Sonidos de la cuenta, que se cortan al revelar. */
    protected bus: GainNode | null = null;
    /** Ruido continuo (viento, aire); la base lo detiene al desmontar. */
    protected ruido: BucleDeRuido | null = null;
    /** Desde la cuenta hasta que termina la revelación. */
    protected sorteando = false;
    protected cifras = 5;
    protected raiz!: HTMLElement;

    private composer: EffectComposer | null = null;
    private bloom: UnrealBloomPass | null = null;
    private entornoGenerado: THREE.Texture | null = null;
    private liviano = false;
    private cuadro = 0;
    private ultimoCuadro = 0;
    private ultimoGolpe = 0;
    private observador: ResizeObserver | null = null;
    private alPerderContexto: (() => void) | null = null;

    protected constructor(private readonly ajustes: AjustesEscena3D) {
        this.camera = new THREE.PerspectiveCamera(
            ajustes.fov,
            16 / 9,
            0.1,
            300,
        );
    }

    montar(raiz: HTMLElement, opciones: OpcionesEscena): void {
        this.raiz = raiz;
        this.cifras = opciones.cifras;
        raiz.innerHTML =
            '<div class="e3d-fondo"></div><div class="vignette"></div>';

        const renderer = new THREE.WebGLRenderer({
            antialias: true,
            alpha: !this.ajustes.opaco,
            powerPreference: 'high-performance',
        });
        this.renderer = renderer;
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = this.ajustes.exposicion;
        if (this.ajustes.sombras) {
            renderer.shadowMap.enabled = true;
            renderer.shadowMap.type = THREE.PCFShadowMap;
        }
        renderer.domElement.className = 'e3d-lienzo';
        raiz.insertBefore(renderer.domElement, raiz.querySelector('.vignette'));

        // Si el navegador suelta la placa de video, la pantalla pasa al Clásico
        this.alPerderContexto = () =>
            opciones.alFallar?.(
                new Error('Se perdió el contexto de la placa de video.'),
            );
        renderer.domElement.addEventListener(
            'webglcontextlost',
            this.alPerderContexto,
        );

        if (this.ajustes.entorno) {
            const generador = new THREE.PMREMGenerator(renderer);
            const sala = salaDeReflejos();
            this.entornoGenerado = generador.fromScene(sala, 0.04).texture;
            this.scene.environment = this.entornoGenerado;
            sala.dispose();
            generador.dispose();
        }
        if (this.ajustes.resplandor) {
            this.composer = new EffectComposer(renderer);
            this.composer.addPass(new RenderPass(this.scene, this.camera));
            this.bloom = new UnrealBloomPass(
                new THREE.Vector2(256, 256),
                ...this.ajustes.resplandor,
            );
            this.composer.addPass(this.bloom);
            this.composer.addPass(new OutputPass());
        }

        this.armar();
        this.aplicarCamara();
        this.observador = new ResizeObserver(() => this.redimensionar());
        this.observador.observe(raiz);
        this.redimensionar();
        this.ultimoCuadro = performance.now();
        // Si un cuadro falla, el número no se vería: la pantalla pasa al Clásico
        const cuadro = cuadroSeguro(
            () => this.dibujarCuadro(),
            (error) => opciones.alFallar?.(error),
        );
        const avanzar = () => {
            if (cuadro()) this.cuadro = requestAnimationFrame(avanzar);
        };
        avanzar();
    }

    abstract cuenta(valor: number): void;

    abstract revelar(carton: string): Promise<void>;

    /** Equipo lento: menos resolución, sin sombras ni resplandor, y lo propio de cada diseño. */
    aliviar(): void {
        if (!this.renderer) return;

        this.liviano = true;
        if (this.ajustes.sombras) {
            this.renderer.shadowMap.enabled = false;
            recompilar(this.scene);
        }
        this.aliviarEscena();
        this.redimensionar();
    }

    desmontar(): void {
        // Primero se deja de escuchar: `liberar` suelta la placa de video a propósito
        if (this.renderer && this.alPerderContexto)
            this.renderer.domElement.removeEventListener(
                'webglcontextlost',
                this.alPerderContexto,
            );
        this.alPerderContexto = null;
        cancelAnimationFrame(this.cuadro);
        this.observador?.disconnect();
        this.animador.detener();
        this.ruido?.stop();
        this.ruido = null;
        Sound.fade(this.bus, 100);
        this.bus = null;
        this.bloom?.dispose();
        this.composer?.dispose();
        if (this.scene.environment !== this.entornoGenerado)
            this.scene.environment?.dispose();
        this.entornoGenerado?.dispose();
        if (this.scene.background instanceof THREE.Texture)
            this.scene.background.dispose();
        liberar(this.scene, this.renderer);
        this.renderer = null;
        this.raiz?.replaceChildren();
    }

    protected abstract armar(): void;

    protected abstract actualizar(dt: number, t: number): void;

    /** Lo propio de cada diseño en modo liviano. */
    protected aliviarEscena(): void {}

    /** Ancho y alto del mundo que se ve a `distancia` de la cámara. */
    protected tamanoVisible(distancia: number): { w: number; h: number } {
        const h =
            2 *
            distancia *
            Math.tan(THREE.MathUtils.degToRad(this.camera.fov / 2));

        return { h, w: h * this.camera.aspect };
    }

    /** Punto del mundo que cae en (x, y) de la pantalla (de -1 a 1), a `distancia` de la cámara. */
    protected puntoEnPantalla(
        x: number,
        y: number,
        distancia: number,
    ): THREE.Vector3 {
        this.aplicarCamara();
        const direccion = new THREE.Vector3(x, y, 0.5)
            .unproject(this.camera)
            .sub(this.camera.position)
            .normalize();

        return this.camera.position
            .clone()
            .addScaledVector(direccion, distancia);
    }

    /** Golpes de bolillas o papeles: solo sorteando y con `separacionMs` entre uno y otro. */
    protected puedeGolpear(separacionMs = 40): boolean {
        const ahora = performance.now();
        if (!this.sorteando || ahora - this.ultimoGolpe < separacionMs)
            return false;

        this.ultimoGolpe = ahora;

        return true;
    }

    /** La tipografía del número, como máximo 500 ms. */
    protected tipografiaLista(): Promise<void> {
        return esperarTipografia(
            () =>
                document.fonts?.load('900 200px Montserrat') ??
                Promise.resolve(),
            (ms) => this.animador.esperar(ms),
        );
    }

    protected aplicarCamara(): void {
        this.camera.position.set(0, this.cam.y, this.cam.z);
        this.camera.lookAt(0, this.cam.ly, 0);
        this.camera.updateMatrixWorld();
    }

    private redimensionar(): void {
        const w = this.raiz.clientWidth;
        const h = this.raiz.clientHeight;
        if (!w || !h || !this.renderer) return;

        const densidad = densidadDeDibujo(
            w,
            h,
            window.devicePixelRatio,
            this.liviano,
        );
        this.renderer.setPixelRatio(densidad);
        this.renderer.setSize(w, h, false);
        this.composer?.setPixelRatio(densidad);
        this.composer?.setSize(w, h);
        this.camera.aspect = w / h;
        this.camera.updateProjectionMatrix();
    }

    private dibujarCuadro(): void {
        if (!this.renderer) return;

        const ahora = performance.now();
        const dt = Math.min(0.05, (ahora - this.ultimoCuadro) / 1000);
        this.ultimoCuadro = ahora;
        this.actualizar(dt, ahora / 1000);
        this.aplicarCamara();
        if (this.composer && !this.liviano) this.composer.render();
        else this.renderer.render(this.scene, this.camera);
    }
}
