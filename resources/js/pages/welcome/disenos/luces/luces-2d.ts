import { Animador } from '../animador';
import type { Escena } from '../escena';
import { starPath } from '../lienzo';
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
import { armarCartel, puntoSobreElMarco, trazosDelCartel } from './cartel';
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

type Papel = 'tree' | 'digit' | 'frame' | 'extra';
type Modo = 'idle' | 'count' | 'go' | 'reveal' | 'final';

interface Lamparita {
    x: number;
    y: number;
    order: number;
    color: string;
    to: string;
    mix: number;
    size: number;
    alpha: number;
    phase: number;
    role: Papel;
    k: number;
}

interface Piso {
    y0: number;
    y1: number;
    w0: number;
    w1: number;
}

const conTransparencia = (hex: string, a: number) => {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${n >> 16},${(n >> 8) & 255},${n & 255},${a})`;
};

function resplandor(hex: string): HTMLCanvasElement {
    const lienzo = document.createElement('canvas');
    lienzo.width = lienzo.height = 128;
    const ctx = lienzo.getContext('2d') as CanvasRenderingContext2D;
    const brillo = ctx.createRadialGradient(64, 64, 0, 64, 64, 64);
    brillo.addColorStop(0, 'rgba(255,255,255,1)');
    brillo.addColorStop(0.07, 'rgba(255,255,255,1)');
    brillo.addColorStop(0.13, hex);
    brillo.addColorStop(0.3, conTransparencia(hex, 0.45));
    brillo.addColorStop(0.6, conTransparencia(hex, 0.1));
    brillo.addColorStop(1, conTransparencia(hex, 0));
    ctx.fillStyle = brillo;
    ctx.fillRect(0, 0, 128, 128);

    return lienzo;
}

/**
 * Navidad · Árbol de luces en 2D, para equipos sin WebGL 2: un árbol de lamparitas que se
 * enciende por pisos con la cuenta y, con el resultado, las lamparitas vuelan a formar el número.
 */
class Luces2D implements Escena {
    private raiz!: HTMLElement;
    private lienzo!: HTMLCanvasElement;
    private ctx!: CanvasRenderingContext2D;
    private readonly animador = new Animador();
    private readonly sprites: Record<string, HTMLCanvasElement> = {};
    private pisos: Piso[] = [];
    private bulbs: Lamparita[] = [];
    private modo: Modo = 'idle';
    private encendidos = 0;
    private readonly arbol = { alpha: 1 };
    private readonly star = { y: 0.372, scale: 1, alpha: 1, glow: 1, burst: 0 };
    private trazos: [Lamparita, Lamparita][] = [];
    private readonly trazo = { alpha: 0, ancho: 0 };
    private W = 0;
    private H = 0;
    private cuadro = 0;
    private observador: ResizeObserver | null = null;
    private bus: GainNode | null = null;
    private activa = false;

    montar(raiz: HTMLElement): void {
        this.raiz = raiz;
        this.activa = true;
        raiz.innerHTML =
            '<div class="c-bg"></div><div class="c-stars"></div><canvas class="c-canvas"></canvas><div class="vignette"></div>';
        this.lienzo = raiz.querySelector('canvas') as HTMLCanvasElement;
        this.ctx = this.lienzo.getContext('2d') as CanvasRenderingContext2D;
        [...COLORES_DE_LUCES, CALIDA, DORADA].forEach((color) => {
            this.sprites[color] = resplandor(color);
        });
        (raiz.querySelector('.c-stars') as HTMLElement).innerHTML = Array.from(
            { length: 70 },
            () =>
                `<i style="left:${azar(0, 100)}%;top:${azar(0, 70)}%;--d:${azar(1.5, 4).toFixed(2)}s;--delay:${azar(0, 4).toFixed(2)}s;--sz:${azar(0.15, 0.45).toFixed(2)}cqh"></i>`,
        ).join('');
        this.armarArbol();
        this.observador = new ResizeObserver(() => this.redimensionar());
        this.observador.observe(raiz);
        this.redimensionar();
        const avanzar = () => {
            this.cuadro = requestAnimationFrame(avanzar);
            this.dibujar(performance.now() / 1000);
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
        this.star.burst = 0;
        this.animador.animar(this.star, {
            burst: 1,
            duration: 1100,
            ease: 'outCubic',
        });
        this.animador.animar(this.star, {
            scale: [
                { to: 1.6, duration: 160 },
                { to: 1.15, duration: 500 },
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
        Sound.fade(this.bus, 200);
        this.modo = 'reveal';
        this.animador.animar(this.arbol, {
            alpha: 0,
            duration: 900,
            ease: 'outQuad',
        });
        this.animador.animar(this.star, {
            alpha: 0,
            scale: 2.4,
            duration: 800,
            ease: 'outQuad',
        });

        if (!esAnimablePorCifra(carton)) {
            this.bulbs.forEach((b) => {
                b.role = 'extra';
                this.animador.animar(b, {
                    alpha: 0,
                    y: b.y + 0.08,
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

        const { puntos, paso, marco } = armarCartel(
            carton,
            this.W / this.H,
            0.05,
        );
        const perimetro = 2 * (marco.x1 - marco.x0) + 2 * (marco.y1 - marco.y0);
        const cantidadDelMarco = Math.floor(
            perimetro / Math.max(0.62 * paso, 0.024),
        );
        // Si el árbol no alcanza, salen más lamparitas de la estrella
        while (this.bulbs.length < puntos.length + cantidadDelMarco)
            this.bulbs.push(
                this.nuevaLamparita(azar(-0.02, 0.02), this.star.y, 2, DORADA),
            );

        const mezcla = [...this.bulbs].sort(() => Math.random() - 0.5);
        const deCifras = mezcla.splice(0, puntos.length);
        const destinos = puntos.map((punto, indice) => ({ ...punto, indice }));
        destinos.sort((a, b) => a.x - b.x || a.y - b.y);
        deCifras.sort((a, b) => a.x - b.x || a.y - b.y);
        const delMarco = mezcla.splice(0, cantidadDelMarco);
        const sobrantes = mezcla;
        const angulo = (x: number, y: number, cy: number) =>
            Math.atan2(y - cy, x);
        const destinosDelMarco = Array.from(
            { length: cantidadDelMarco },
            (_, i) => ({
                ...puntoSobreElMarco(
                    marco.x0,
                    marco.y0,
                    marco.x1,
                    marco.y1,
                    (i / cantidadDelMarco) * perimetro,
                ),
                i,
            }),
        );
        destinosDelMarco.sort(
            (a, b) => angulo(a.x, a.y, 0.49) - angulo(b.x, b.y, 0.49),
        );
        delMarco.sort(
            (a, b) => angulo(a.x, a.y, 0.66) - angulo(b.x, b.y, 0.66),
        );
        const tamanoCifra = Math.max(0.7, (1.9 * paso) / 0.05);
        const tamanoMarco = Math.max(0.5, (0.95 * paso) / 0.05);
        const espera = pasoEntreCifras(carton.length);

        const lamparitaDe: Lamparita[] = [];
        deCifras.forEach((b, i) => {
            const destino = destinos[i];
            lamparitaDe[destino.indice] = b;
            b.role = 'digit';
            b.to = CALIDA;
            this.animador.animar(b, {
                x: destino.x,
                y: destino.y,
                mix: 1,
                size: tamanoCifra,
                duration: VUELO_MS,
                delay: destino.k * espera + azar(0, DESORDEN_MS),
                ease: 'inOutCubic',
            });
        });
        // Trazos entre lamparitas vecinas: el número se lee como un cartel luminoso
        this.trazos = trazosDelCartel(puntos).map(([a, b]) => [
            lamparitaDe[a],
            lamparitaDe[b],
        ]);
        this.trazo.alpha = 0;
        this.trazo.ancho = paso;
        void this.animador.esperar(TRAZOS_MS).then(() => {
            if (this.activa)
                this.animador.animar(this.trazo, {
                    alpha: 1,
                    duration: 700,
                    ease: 'outQuad',
                });
        });
        delMarco.forEach((b, i) => {
            const destino = destinosDelMarco[i];
            b.role = 'frame';
            b.k = destino.i;
            b.to = DORADA;
            this.animador.animar(b, {
                x: destino.x,
                y: destino.y,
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
                y: b.y + 0.08,
                duration: 800,
                ease: 'outQuad',
            });
        });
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

    desmontar(): void {
        this.activa = false;
        cancelAnimationFrame(this.cuadro);
        this.observador?.disconnect();
        this.animador.detener();
        Sound.fade(this.bus, 100);
        this.bus = null;
        this.raiz.replaceChildren();
    }

    private nuevaLamparita(
        x: number,
        y: number,
        order: number,
        color: string,
    ): Lamparita {
        return {
            x,
            y,
            order,
            color,
            to: CALIDA,
            mix: 0,
            size: 1,
            alpha: 1,
            phase: azar(0, Math.PI * 2),
            role: 'tree',
            k: 0,
        };
    }

    /** Coordenadas en unidades de alto de pantalla: x desde el centro, y desde arriba. */
    private armarArbol(): void {
        this.pisos = [
            { y0: 0.4, y1: 0.585, w0: 0, w1: 0.13 },
            { y0: 0.535, y1: 0.75, w0: 0.05, w1: 0.19 },
            { y0: 0.69, y1: 0.93, w0: 0.075, w1: 0.25 },
        ];
        const puntos: { x: number; y: number; piso: number }[] = [];
        const agregar = (x: number, y: number, piso: number) => {
            if (!puntos.some((p) => Math.hypot(p.x - x, p.y - y) < 0.014))
                puntos.push({ x, y, piso });
        };
        const PASO = 0.021;
        this.pisos.forEach((piso, indice) => {
            for (const lado of [-1, 1]) {
                const n = Math.round(
                    Math.hypot(piso.w1 - piso.w0, piso.y1 - piso.y0) / PASO,
                );
                for (let i = 0; i <= n; i++) {
                    const u = i / n;
                    agregar(
                        lado * (piso.w0 + (piso.w1 - piso.w0) * u),
                        piso.y0 + (piso.y1 - piso.y0) * u,
                        indice,
                    );
                }
            }
            [0.3, 0.62, 1].forEach((u) => {
                const y = piso.y0 + (piso.y1 - piso.y0) * u;
                const medio = piso.w0 + (piso.w1 - piso.w0) * u;
                const comba = 0.035 * (0.5 + u * 0.5);
                const n = Math.max(3, Math.round((medio * 2.25) / PASO));
                for (let i = 0; i <= n; i++) {
                    const s = i / n;
                    agregar(
                        -medio + 2 * medio * s,
                        y - 0.012 + comba * 4 * s * (1 - s),
                        indice,
                    );
                }
            });
        });
        this.bulbs = puntos.map((p, i) =>
            this.nuevaLamparita(
                p.x,
                p.y,
                2 - p.piso,
                COLORES_DE_LUCES[(i * 7 + p.piso) % COLORES_DE_LUCES.length],
            ),
        );
    }

    private redimensionar(): void {
        const densidad = Math.min(window.devicePixelRatio, 2);
        this.W = this.raiz.clientWidth;
        this.H = this.raiz.clientHeight;
        this.lienzo.width = this.W * densidad;
        this.lienzo.height = this.H * densidad;
        this.ctx.setTransform(densidad, 0, 0, densidad, 0, 0);
    }

    private brillo(b: Lamparita, t: number): number {
        switch (this.modo) {
            case 'idle':
                return (
                    0.45 +
                    0.55 *
                        (0.5 + 0.5 * Math.sin(t * 2.4 + b.phase)) *
                        (0.6 + 0.4 * Math.sin(t * 1.3 - b.y * 18))
                );
            case 'count':
                return b.order < this.encendidos
                    ? 0.85 + 0.15 * Math.sin(t * 10 + b.phase)
                    : 0.12;
            case 'go':
                return (
                    0.25 +
                    0.75 *
                        Math.pow(
                            0.5 + 0.5 * Math.sin(t * 16 - b.y * 55 + b.x * 30),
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

    private dibujar(t: number): void {
        const { ctx, W, H } = this;
        if (!W || !H) return;

        ctx.clearRect(0, 0, W, H);
        const cx = W / 2;
        if (this.arbol.alpha > 0.01) {
            ctx.globalCompositeOperation = 'source-over';
            ctx.globalAlpha = this.arbol.alpha;
            for (const piso of this.pisos) {
                const verde = ctx.createLinearGradient(
                    0,
                    piso.y0 * H,
                    0,
                    piso.y1 * H,
                );
                verde.addColorStop(0, 'rgba(18,70,44,.55)');
                verde.addColorStop(1, 'rgba(6,30,18,.8)');
                ctx.fillStyle = verde;
                ctx.beginPath();
                ctx.moveTo(cx - piso.w0 * H, piso.y0 * H);
                ctx.lineTo(cx + piso.w0 * H, piso.y0 * H);
                ctx.lineTo(cx + piso.w1 * H, piso.y1 * H);
                ctx.quadraticCurveTo(
                    cx,
                    (piso.y1 + 0.03) * H,
                    cx - piso.w1 * H,
                    piso.y1 * H,
                );
                ctx.closePath();
                ctx.fill();
            }
            ctx.fillStyle = 'rgba(40,22,12,.85)';
            ctx.fillRect(cx - 0.025 * H, 0.94 * H, 0.05 * H, 0.05 * H);
        }
        ctx.globalCompositeOperation = 'lighter';
        if (this.trazos.length && this.trazo.alpha > 0.01) {
            ctx.lineCap = 'round';
            ctx.strokeStyle = '#ffd68c';
            ctx.beginPath();
            for (const [a, b] of this.trazos) {
                ctx.moveTo(cx + a.x * H, a.y * H);
                ctx.lineTo(cx + b.x * H, b.y * H);
            }
            ctx.globalAlpha = 0.16 * this.trazo.alpha;
            ctx.lineWidth = this.trazo.ancho * H * 0.95;
            ctx.stroke();
            ctx.globalAlpha = 0.4 * this.trazo.alpha;
            ctx.lineWidth = this.trazo.ancho * H * 0.3;
            ctx.stroke();
        }
        for (const b of this.bulbs) {
            const brillo = this.brillo(b, t);
            if (brillo < 0.02) continue;
            const px = cx + b.x * H;
            const py = b.y * H;
            const g = H * 0.05 * b.size * (0.55 + 0.45 * brillo);
            if (b.mix < 1) {
                ctx.globalAlpha = brillo * (1 - b.mix);
                ctx.drawImage(
                    this.sprites[b.color],
                    px - g / 2,
                    py - g / 2,
                    g,
                    g,
                );
            }
            if (b.mix > 0) {
                ctx.globalAlpha = brillo * b.mix;
                ctx.drawImage(this.sprites[b.to], px - g / 2, py - g / 2, g, g);
            }
        }
        this.dibujarEstrella(t);
        ctx.globalAlpha = 1;
        ctx.globalCompositeOperation = 'source-over';
    }

    private dibujarEstrella(t: number): void {
        const s = this.star;
        if (s.alpha < 0.01) return;

        const { ctx, W, H } = this;
        const px = W / 2;
        const py = s.y * H;
        const R = H * 0.042 * s.scale;
        ctx.globalCompositeOperation = 'lighter';
        ctx.globalAlpha = s.alpha * (0.55 + 0.25 * Math.sin(t * 3)) * s.glow;
        const g = R * 7;
        ctx.drawImage(this.sprites[DORADA], px - g / 2, py - g / 2, g, g);
        if (s.burst > 0 && s.burst < 1) {
            ctx.globalAlpha = (1 - s.burst) * s.alpha;
            ctx.strokeStyle = '#ffe9a8';
            ctx.lineWidth = H * 0.008 * (1 - s.burst);
            ctx.beginPath();
            ctx.arc(px, py, R + s.burst * H * 0.6, 0, Math.PI * 2);
            ctx.stroke();
            for (let k = 0; k < 12; k++) {
                const a = (k / 12) * Math.PI * 2 + 0.2;
                const r0 = R + s.burst * H * 0.15;
                const r1 = R + s.burst * H * 0.45;
                ctx.beginPath();
                ctx.moveTo(px + Math.cos(a) * r0, py + Math.sin(a) * r0);
                ctx.lineTo(px + Math.cos(a) * r1, py + Math.sin(a) * r1);
                ctx.stroke();
            }
        }
        ctx.globalCompositeOperation = 'source-over';
        ctx.globalAlpha = s.alpha;
        const oro = ctx.createLinearGradient(px, py - R, px, py + R);
        oro.addColorStop(0, '#fff8d6');
        oro.addColorStop(0.5, '#ffd34d');
        oro.addColorStop(1, '#d08f10');
        ctx.fillStyle = oro;
        starPath(ctx, px, py, R, R * 0.45, 5);
        ctx.fill();
    }
}

export default function crearLuces2D(): Escena {
    return new Luces2D();
}
