import { animate, stagger, type JSAnimation } from 'animejs';
import type { Escena, OpcionesEscena } from '../escena';
import {
    agruparCifras,
    esAnimablePorCifra,
    repartirEnRenglones,
} from '../numeros';
import {
    bell,
    chord,
    jingleMelody,
    noiseHit,
    sfx,
    Sound,
    whoosh,
} from '../sonido';
import './esferas.css';
import { duracionDeLaSalida, ritmoDeFrenado, SALIDA } from './ritmo';

type Objetivos = Parameters<typeof animate>[0];
type Parametros = Parameters<typeof animate>[1];

const azar = (min: number, max: number) => min + Math.random() * (max - min);

/** Brillo, color, sombra, cifra y sombra de la cifra de cada esfera. */
const PALETAS = [
    ['#fff6cf', '#e3ab2a', '#5e3b04', '#5a0a12', 'rgba(255,255,255,.55)'],
    ['#c9ffe2', '#1f9d5c', '#05331e', '#fff3c4', 'rgba(0,0,0,.6)'],
    ['#ffc2c9', '#d8203c', '#45030e', '#fff3c4', 'rgba(0,0,0,.6)'],
    ['#ffffff', '#b4bfd3', '#3a4459', '#0f2a5c', 'rgba(255,255,255,.6)'],
];
const CELDAS = Array.from(
    { length: 40 },
    (_, k) => `<span><b>${k % 10}</b></span>`,
).join('');
const COPO = `<svg viewBox="-50 -50 100 100"><g stroke="currentColor" stroke-width="7" stroke-linecap="round" fill="none">${[
    0, 60, 120,
]
    .map(
        (a) =>
            `<g transform="rotate(${a})"><line x1="0" y1="-42" x2="0" y2="42"/><path d="M-12 -30 L0 -18 L12 -30 M-12 30 L0 18 L12 30"/></g>`,
    )
    .join('')}</g></svg>`;
/** Con más de 18 cifras no se arman guirnaldas: el número se muestra como texto. */
const ESFERAS_DE_RESERVA = 5;
const MAXIMO_ENTERO = 7;

interface Linea {
    el: HTMLDivElement;
    fila: HTMLDivElement;
    guirnalda: HTMLCanvasElement;
    luces: HTMLDivElement;
    semilla: number;
}

interface Esfera {
    el: HTMLDivElement;
    linea: Linea;
    grupo: number;
    bola: HTMLDivElement;
    tira: HTMLDivElement;
    tapa: HTMLDivElement;
    pos: number;
    velocidad: number;
    girando: boolean;
    fuera: boolean;
}

function elemento<T extends Element>(raiz: ParentNode, selector: string): T {
    return raiz.querySelector(selector) as T;
}

/**
 * Navidad · Esferas del árbol: una guirnalda de esferas cuyos números giran como rodillos.
 * Giran solo como adorno; cada esfera frena en la cifra del cartón que devolvió el servidor.
 */
class Esferas implements Escena {
    private raiz!: HTMLElement;
    private grupo!: HTMLDivElement;
    private efectos!: HTMLDivElement;
    private lineas: Linea[] = [];
    private esferas: Esfera[] = [];
    private multi = false;
    private activa = false;
    private cuadro = 0;
    private ultimo = 0;
    private observador: ResizeObserver | null = null;
    private vaiven: JSAnimation | null = null;
    private bus: GainNode | null = null;
    private readonly animaciones = new Set<JSAnimation>();
    private readonly esperas = new Set<() => void>();

    montar(raiz: HTMLElement, { cifras }: OpcionesEscena): void {
        this.raiz = raiz;
        this.activa = true;
        const preparadas =
            cifras > 18 ? ESFERAS_DE_RESERVA : Math.max(1, cifras);
        const renglones = repartirEnRenglones(
            agruparCifras('0'.repeat(preparadas)),
        );
        this.multi = preparadas > MAXIMO_ENTERO;

        raiz.innerHTML = `<div class="b-bg"></div><div class="b-pattern"></div><div class="b-sparkles"></div>
            <div class="b-group${this.multi ? ' multi' : ''}"></div><div class="b-fx"></div><div class="vignette"></div>`;
        this.grupo = elemento(raiz, '.b-group');
        this.efectos = elemento(raiz, '.b-fx');
        elemento<HTMLDivElement>(raiz, '.b-sparkles').innerHTML = Array.from(
            { length: 50 },
            () =>
                `<i style="left:${azar(0, 100)}%;top:${azar(0, 100)}%;--d:${azar(1.2, 3.2).toFixed(2)}s;--delay:${azar(0, 3).toFixed(2)}s;--sz:${azar(0.3, 0.9).toFixed(2)}cqh"></i>`,
        ).join('');

        let grupo = 0;
        renglones.forEach((grupos) => {
            const linea = this.agregarLinea();
            grupos.forEach((cifrasDelGrupo, indice) => {
                [...cifrasDelGrupo].forEach((_, cifra) =>
                    this.agregarEsfera(linea, indice > 0 && cifra === 0, grupo),
                );
                grupo++;
            });
        });
        this.acomodar();

        this.ultimo = performance.now();
        const avanzar = () => {
            this.cuadro = requestAnimationFrame(avanzar);
            const ahora = performance.now();
            const dt = Math.min(0.05, (ahora - this.ultimo) / 1000);
            this.ultimo = ahora;
            for (const esfera of this.esferas) {
                if (esfera.girando) {
                    esfera.pos += esfera.velocidad * dt;
                    this.dibujar(esfera);
                }
            }
        };
        avanzar();

        this.observador = new ResizeObserver(() =>
            this.lineas.forEach((linea) => this.dibujarGuirnalda(linea)),
        );
        this.observador.observe(this.grupo);
        this.vaiven = animate(
            this.esferas.map((esfera) => esfera.el),
            {
                rotate: { from: -2.5, to: 2.5 },
                duration: 1700,
                ease: 'inOutSine',
                loop: true,
                alternate: true,
                delay: stagger(120),
            },
        );
    }

    cuenta(valor: number): void {
        this.vaiven?.pause();
        const elementos = this.esferas.map((esfera) => esfera.el);

        if (valor > 0) {
            const amplitud = (this.multi ? 3 : 5) + (3 - valor) * 4;
            this.animar(elementos, {
                rotate: [
                    { to: amplitud, duration: 220, ease: 'outQuad' },
                    { to: -amplitud * 0.6, duration: 320, ease: 'inOutQuad' },
                    { to: 0, duration: 380, ease: 'outQuad' },
                ],
                delay: stagger(this.multi ? 25 : 55),
            });
            sfx((t) => {
                bell(
                    [1318.5, 1568, 1760][Math.min(2, Math.max(0, 3 - valor))],
                    t,
                    0.1,
                    0.9,
                );
                for (let i = 0; i < 4; i++)
                    bell(azar(2200, 3400), t + 0.05 + i * 0.07, 0.035, 0.5);
            });
            return;
        }

        // ¡YA!: los números de adorno empiezan a girar mientras se espera el resultado
        this.esferas.forEach((esfera) => this.girar(esfera));
        this.animar(
            this.esferas.map((esfera) => esfera.tapa),
            { opacity: 0, scale: 1.6, duration: 350, ease: 'outQuad' },
        );
        this.animar(elementos, {
            rotate: [
                { to: 3, duration: 120 },
                { to: -3, duration: 120 },
                { to: 0, duration: 160 },
            ],
            delay: stagger(this.multi ? 15 : 30),
        });
        sfx((t) => {
            whoosh(t, 0.6, 400, 5000, 0.14);
            Sound.fade(this.bus, 100);
            this.bus = Sound.bus();
            for (let i = 0; i < 110; i++)
                noiseHit(t + 0.3 + i / 16, {
                    freq: 3200,
                    q: 3,
                    vol: 0.06,
                    decay: 0.03,
                    dest: this.bus,
                });
        });
    }

    async revelar(carton: string): Promise<void> {
        if (!esAnimablePorCifra(carton)) return this.revelarTexto(carton);

        const cifras = [...carton].map(Number);
        const n = cifras.length;

        while (this.esferas.length < n) {
            const esfera = this.agregarEsfera(
                this.lineas[this.lineas.length - 1],
                false,
                0,
            );
            esfera.tapa.style.opacity = '0';
            this.girar(esfera);
            this.acomodar();
        }

        let activas = this.esferas;
        let previo = 0;
        if (n < this.esferas.length) {
            previo = duracionDeLaSalida(this.esferas.length - n, this.multi);
            await this.sacarSobrantes(n);
            if (!this.activa) return;
            activas = this.esferas.slice(0, n);
        }

        const grupos = activas[n - 1].grupo + 1;
        const ritmo = ritmoDeFrenado(n, grupos, previo);
        await Promise.all(
            activas.map((esfera, i) =>
                this.esperar(
                    ritmo.inicio +
                        i * ritmo.entreEsferas +
                        esfera.grupo * ritmo.pausaPorGrupo,
                ).then(() => this.frenar(esfera, cifras[i], i, ritmo.frenado)),
            ),
        );
        if (!this.activa) return;

        Sound.fade(this.bus, 150);
        this.animar(
            activas.map((esfera) => esfera.el),
            {
                translateY: [
                    {
                        to: -this.raiz.clientHeight * 0.03,
                        duration: 220,
                        ease: 'outQuad',
                    },
                    { to: 0, duration: 420, ease: 'outBounce' },
                ],
                delay: stagger(this.multi ? 25 : 70, { from: 'center' }),
            },
        );
        this.festejar();
        await this.esperar(700);
    }

    desmontar(): void {
        this.activa = false;
        cancelAnimationFrame(this.cuadro);
        this.observador?.disconnect();
        this.vaiven?.cancel();
        this.animaciones.forEach((animacion) => animacion.cancel());
        this.animaciones.clear();
        // Una revelación en curso termina enseguida: el flujo del sorteo nunca queda esperando
        [...this.esperas].forEach((listo) => listo());
        Sound.fade(this.bus, 100);
        this.bus = null;
        this.raiz.replaceChildren();
    }

    /** El cartón tiene menos cifras que las esferas: las que sobran se van volando y el resto se acomoda. */
    private async sacarSobrantes(n: number): Promise<void> {
        const sobrantes = this.esferas.slice(n);
        const activas = this.esferas.slice(0, n);
        const lineasVacias = this.lineas.filter(
            (linea) => !activas.some((esfera) => esfera.linea === linea),
        );
        const salida = this.multi ? SALIDA.corta : SALIDA.larga;
        const antes = activas.map(
            (esfera) => esfera.el.getBoundingClientRect().left,
        );

        lineasVacias.forEach((linea) =>
            this.animar(linea.el, {
                opacity: 0,
                duration: salida.vuelo,
                ease: 'outQuad',
            }),
        );
        await this.jugar(
            sobrantes.map((esfera) => esfera.el),
            {
                translateY: -this.raiz.clientHeight * 0.6,
                opacity: 0,
                rotate: 25,
                duration: salida.vuelo,
                ease: 'inBack(1.4)',
                delay: stagger(salida.escalon),
            },
        );
        if (!this.activa) return;

        sobrantes.forEach((esfera) => {
            esfera.el.style.display = 'none';
            esfera.girando = false;
            esfera.fuera = true;
        });
        // Hasta 7 cifras el número se lee entero, sin separar en grupos
        if (n <= MAXIMO_ENTERO)
            activas.forEach((esfera) =>
                esfera.el.classList.remove('group-start'),
            );
        this.acomodar();
        activas.forEach((esfera, i) => {
            const dx = antes[i] - esfera.el.getBoundingClientRect().left;
            this.animar(esfera.el, {
                translateX: { from: dx, to: 0 },
                duration: 550,
                ease: 'outCubic',
            });
        });
        await this.esperar(salida.reacomodo);
    }

    /** Letras o más de 18 cifras: las esferas frenan en su copo de nieve y el número sale entero en un recuadro. */
    private async revelarTexto(carton: string): Promise<void> {
        this.esferas.forEach((esfera) => {
            esfera.girando = false;
            esfera.el.classList.remove('spinning');
        });
        Sound.fade(this.bus, 150);
        this.animar(
            this.esferas.map((esfera) => esfera.tapa),
            { opacity: 1, scale: 1, duration: 350, ease: 'outQuad' },
        );
        this.grupo.classList.add('texto');

        const raiz = this.raiz.getBoundingClientRect();
        const filas = this.lineas.map((linea) =>
            linea.fila.getBoundingClientRect(),
        );
        const centro =
            (Math.min(...filas.map((fila) => fila.top)) +
                Math.max(...filas.map((fila) => fila.bottom))) /
                2 -
            raiz.top;

        const posicion = document.createElement('div');
        posicion.className = 'b-texto-pos';
        posicion.style.top = `${centro}px`;
        const caja = document.createElement('div');
        caja.className = 'b-texto';
        caja.textContent = carton;
        caja.style.fontSize = `min(14cqh, ${(88 / (Math.max(1, carton.length) * 0.72)).toFixed(2)}cqw)`;
        posicion.appendChild(caja);
        this.raiz.appendChild(posicion);

        await this.jugar(caja, {
            opacity: { from: 0, to: 1 },
            scale: { from: 0.6, to: 1 },
            duration: 600,
            ease: 'outBack(1.4)',
        });
        if (!this.activa) return;

        this.festejar();
        await this.esperar(700);
    }

    private agregarLinea(): Linea {
        const el = document.createElement('div');
        el.className = 'b-line';
        el.innerHTML =
            '<div class="b-row"></div><canvas class="b-garland"></canvas><div class="b-lights"></div>';
        this.grupo.appendChild(el);
        const linea: Linea = {
            el,
            fila: elemento(el, '.b-row'),
            guirnalda: elemento(el, '.b-garland'),
            luces: elemento(el, '.b-lights'),
            semilla: 7 + this.lineas.length * 977,
        };
        this.lineas.push(linea);

        return linea;
    }

    private agregarEsfera(
        linea: Linea,
        empiezaGrupo: boolean,
        grupo: number,
    ): Esfera {
        const paleta = PALETAS[this.esferas.length % PALETAS.length];
        const el = document.createElement('div');
        el.className = empiezaGrupo ? 'orn group-start' : 'orn';
        el.style.cssText = `--c1:${paleta[0]};--c2:${paleta[1]};--c3:${paleta[2]};--digit:${paleta[3]};--dshadow:${paleta[4]}`;
        el.innerHTML = `<div class="orn-string"></div><div class="orn-cap"></div><div class="orn-ball"><div class="orn-strip">${CELDAS}</div><div class="orn-cover">${COPO}</div><div class="orn-shine"></div></div>`;
        linea.fila.appendChild(el);
        const esfera: Esfera = {
            el,
            linea,
            grupo,
            bola: elemento(el, '.orn-ball'),
            tira: elemento(el, '.orn-strip'),
            tapa: elemento(el, '.orn-cover'),
            pos: Math.floor(azar(0, 10)),
            velocidad: 0,
            girando: false,
            fuera: false,
        };
        this.dibujar(esfera);
        this.esferas.push(esfera);

        return esfera;
    }

    private girar(esfera: Esfera): void {
        esfera.girando = true;
        esfera.velocidad = azar(17, 23);
        esfera.el.classList.add('spinning');
    }

    private acomodar(): void {
        const porLinea = this.lineas.map(
            (linea) =>
                this.esferas.filter(
                    (esfera) => esfera.linea === linea && !esfera.fuera,
                ).length,
        );
        const n = Math.max(1, ...porLinea);
        const tamano = this.multi
            ? `min(${((84 - 16) / n).toFixed(2)}cqw, 13cqh)`
            : `min(${Math.min(15, 78 / n).toFixed(2)}cqw, 26cqh)`;
        this.grupo.style.setProperty('--s', tamano);
    }

    private dibujar(esfera: Esfera): void {
        const desplazamiento = (((esfera.pos % 10) + 10) % 10) + 10;
        esfera.tira.style.transform = `translateY(${-desplazamiento}em)`;
    }

    private frenar(
        esfera: Esfera,
        cifra: number,
        indice: number,
        frenado: number,
    ): Promise<void> {
        esfera.girando = false;
        const actual = Math.ceil(esfera.pos);
        const destino =
            actual + 10 + ((((cifra - (actual % 10)) % 10) + 10) % 10);
        const quitarGiro = window.setTimeout(
            () => esfera.el.classList.remove('spinning'),
            frenado * 0.6,
        );

        return this.jugar(esfera, {
            pos: destino,
            duration: frenado,
            ease: 'outBack(1.1)',
            onUpdate: () => this.dibujar(esfera),
        }).then(() => {
            clearTimeout(quitarGiro);
            if (!this.activa) return;

            esfera.pos = destino;
            esfera.el.classList.remove('spinning');
            this.dibujar(esfera);
            this.animar(esfera.bola, {
                filter: [
                    { to: 'brightness(1.9)', duration: 110 },
                    { to: 'brightness(1)', duration: 600 },
                ],
            });
            this.animar(esfera.el, {
                rotate: [
                    { to: 4, duration: 150 },
                    { to: 0, duration: 500, ease: 'outElastic(1, .4)' },
                ],
            });
            this.destello(esfera);
            sfx((t) =>
                bell(
                    [1046.5, 1174.66, 1318.51, 1567.98, 1760, 2093][indice % 6],
                    t,
                    0.14,
                    1.2,
                ),
            );
        });
    }

    private destello(esfera: Esfera): void {
        const escenario = this.raiz.getBoundingClientRect();
        const bola = esfera.bola.getBoundingClientRect();
        const cx = bola.left - escenario.left + bola.width / 2;
        const cy = bola.top - escenario.top + bola.height / 2;

        for (let k = 0; k < (this.multi ? 8 : 16); k++) {
            const chispa = document.createElement('i');
            chispa.className = 'spark';
            chispa.style.left = `${cx}px`;
            chispa.style.top = `${cy}px`;
            this.efectos.appendChild(chispa);
            const angulo = azar(0, Math.PI * 2);
            const distancia = azar(0.45, 0.95) * bola.width;
            this.animar(chispa, {
                translateX: Math.cos(angulo) * distancia,
                translateY: Math.sin(angulo) * distancia,
                rotate: azar(-180, 180),
                scale: [
                    { to: azar(0.8, 1.4), duration: 160 },
                    { to: 0, duration: azar(500, 800) },
                ],
                duration: 900,
                ease: 'outCubic',
                onComplete: () => chispa.remove(),
            });
        }
    }

    /** Acorde, estribillo y confeti al quedar el número a la vista. */
    private festejar(): void {
        sfx((t) => {
            chord([523.25, 659.25, 783.99, 1046.5], t, 0.08);
            jingleMelody(t + 0.2);
        });

        const ancho = this.raiz.clientWidth;
        const alto = this.raiz.clientHeight;
        const colores = ['#ffd56b', '#f7f1e1', '#e8324d', '#2fbf73', '#e3ab2a'];
        for (let k = 0; k < 90; k++) {
            const papel = document.createElement('i');
            papel.className = 'conf';
            papel.style.left = `${azar(0, ancho)}px`;
            papel.style.top = '-4%';
            papel.style.background = colores[k % colores.length];
            this.efectos.appendChild(papel);
            this.animar(papel, {
                translateY: alto * 1.12,
                translateX: azar(-0.08, 0.08) * ancho,
                rotate: azar(360, 1080),
                duration: azar(2600, 4200),
                delay: azar(0, 900),
                ease: 'linear',
                onComplete: () => papel.remove(),
            });
        }
    }

    private dibujarGuirnalda(linea: Linea): void {
        const lienzo = linea.guirnalda;
        const w = lienzo.clientWidth;
        const h = lienzo.clientHeight;
        if (!w || !h) return;

        const dpr = Math.min(window.devicePixelRatio, 2);
        lienzo.width = w * dpr;
        lienzo.height = h * dpr;
        const ctx = lienzo.getContext('2d');
        if (!ctx) return;

        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        const yEn = (x: number) =>
            h * 0.42 + h * 0.22 * Math.sin((Math.PI * x) / w);
        let semilla = linea.semilla;
        const aleatorio = () =>
            (semilla = (semilla * 16807) % 2147483647) / 2147483647;
        const verdes = ['#0a2d1b', '#0e3b24', '#145a33', '#1b6b3d', '#237a47'];

        ctx.lineCap = 'round';
        ctx.lineWidth = Math.max(1, h * 0.028);
        for (let i = 0; i < w * 1.6; i++) {
            const x = aleatorio() * w;
            const y = yEn(x) + (aleatorio() - 0.5) * h * 0.5;
            const largo = h * (0.12 + aleatorio() * 0.14);
            const angulo =
                (aleatorio() - 0.5) * Math.PI * 1.2 +
                (aleatorio() < 0.5 ? 0 : Math.PI);
            ctx.strokeStyle = verdes[Math.floor(aleatorio() * verdes.length)];
            ctx.beginPath();
            ctx.moveTo(x, y);
            ctx.lineTo(
                x + Math.cos(angulo) * largo,
                y + Math.sin(angulo) * largo,
            );
            ctx.stroke();
        }

        ctx.strokeStyle = 'rgba(240,200,100,.9)';
        ctx.lineWidth = h * 0.045;
        ctx.beginPath();
        for (let x = 0; x <= w; x += 4) {
            const y = yEn(x) + Math.sin(x / (h * 0.6)) * h * 0.18;
            if (x === 0) ctx.moveTo(x, y);
            else ctx.lineTo(x, y);
        }
        ctx.stroke();

        for (let i = 0; i < w / 22; i++) {
            const x = aleatorio() * w;
            const y = yEn(x) + (aleatorio() - 0.5) * h * 0.35;
            const r = h * 0.05;
            const brillo = ctx.createRadialGradient(
                x - r * 0.3,
                y - r * 0.3,
                r * 0.1,
                x,
                y,
                r,
            );
            brillo.addColorStop(0, '#ff8a8a');
            brillo.addColorStop(0.5, '#d0102a');
            brillo.addColorStop(1, '#5a0010');
            ctx.fillStyle = brillo;
            ctx.beginPath();
            ctx.arc(x, y, r, 0, Math.PI * 2);
            ctx.fill();
        }

        const colores = ['#ffd98a', '#fff1c9', '#ffb84d'];
        const cantidad = this.multi ? 22 : 30;
        linea.luces.innerHTML = Array.from({ length: cantidad }, (_, i) => {
            const x = ((i + 0.5) / cantidad) * w;
            const y = yEn(x) + Math.sin(x / (h * 0.6) + 1.6) * h * 0.2;

            return `<i style="left:${x}px;top:${y}px;--lc:${colores[i % 3]};--d:${azar(0.8, 1.8).toFixed(2)}s;--delay:${azar(0, 1.5).toFixed(2)}s"></i>`;
        }).join('');
    }

    /** Anima y recuerda la animación para cancelarla al desmontar. */
    private animar(objetivos: Objetivos, parametros: Parametros): JSAnimation {
        const alTerminar = parametros.onComplete;
        const animacion: JSAnimation = animate(objetivos, {
            ...parametros,
            onComplete: (self: JSAnimation) => {
                this.animaciones.delete(animacion);
                alTerminar?.(self);
            },
        });
        this.animaciones.add(animacion);

        return animacion;
    }

    /** Resuelve al terminar la animación, o enseguida si la escena se desmonta. */
    private jugar(objetivos: Objetivos, parametros: Parametros): Promise<void> {
        return new Promise((resolve) => {
            const listo = () => {
                this.esperas.delete(listo);
                resolve();
            };
            this.esperas.add(listo);
            const alTerminar = parametros.onComplete;
            this.animar(objetivos, {
                ...parametros,
                onComplete: (self: JSAnimation) => {
                    alTerminar?.(self);
                    listo();
                },
            });
        });
    }

    /** Espera, o termina enseguida si la escena se desmonta. */
    private esperar(ms: number): Promise<void> {
        return new Promise((resolve) => {
            const temporizador = window.setTimeout(() => listo(), ms);
            const listo = () => {
                clearTimeout(temporizador);
                this.esperas.delete(listo);
                resolve();
            };
            this.esperas.add(listo);
        });
    }
}

export default function crearEsferas(): Escena {
    return new Esferas();
}
