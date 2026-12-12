/**
 * Sonidos de los diseños festivos. Todo se genera en el navegador con WebAudio, sin archivos.
 * El navegador solo permite sonido después de un clic o una tecla en la página (`Sound.unlock`).
 */

const VOLUMEN = 0.9;

const azar = (min: number, max: number) => min + Math.random() * (max - min);

type AudioContextConstructor = typeof AudioContext;

interface Motor {
    ctx: AudioContext | null;
    master: GainNode | null;
    comp: DynamicsCompressorNode | null;
    enabled: boolean;
    unlock(): void;
    newMaster(): void;
    /** Corta lo que esté sonando, por ejemplo al cambiar de escena. */
    cut(): void;
    setEnabled(on: boolean): void;
    bus(): GainNode | null;
    fade(bus: GainNode | null, ms?: number): void;
}

export const Sound: Motor = {
    ctx: null,
    master: null,
    comp: null,
    enabled: true,
    unlock() {
        if (typeof window === 'undefined') return;

        const Contexto: AudioContextConstructor | undefined =
            window.AudioContext ??
            (
                window as unknown as {
                    webkitAudioContext?: AudioContextConstructor;
                }
            ).webkitAudioContext;
        if (!Contexto) return;

        if (!this.ctx) {
            this.ctx = new Contexto();
            this.comp = this.ctx.createDynamicsCompressor();
            this.comp.connect(this.ctx.destination);
            this.newMaster();
        }
        if (this.ctx.state === 'suspended') void this.ctx.resume();
    },
    newMaster() {
        if (!this.ctx || !this.comp) return;

        this.master = this.ctx.createGain();
        this.master.gain.value = this.enabled ? VOLUMEN : 0;
        this.master.connect(this.comp);
    },
    cut() {
        if (!this.ctx || !this.master) return;

        const anterior = this.master;
        anterior.gain.setTargetAtTime(0, this.ctx.currentTime, 0.03);
        setTimeout(() => anterior.disconnect(), 400);
        this.newMaster();
    },
    setEnabled(on) {
        this.enabled = on;
        if (this.ctx && this.master)
            this.master.gain.setTargetAtTime(
                on ? VOLUMEN : 0,
                this.ctx.currentTime,
                0.05,
            );
    },
    bus() {
        if (!this.ctx || !this.master) return null;

        const gain = this.ctx.createGain();
        gain.connect(this.master);

        return gain;
    },
    fade(bus, ms = 300) {
        if (!bus || !this.ctx) return;

        bus.gain.setTargetAtTime(0, this.ctx.currentTime, ms / 3000);
        setTimeout(() => bus.disconnect(), ms + 500);
    },
};

/** Ejecuta un efecto solo si hay sonido habilitado. Un error de audio nunca frena la animación. */
export function sfx(efecto: (t: number) => void): void {
    if (!Sound.ctx || !Sound.enabled) return;

    try {
        efecto(Sound.ctx.currentTime + 0.02);
    } catch (error) {
        console.warn(error);
    }
}

function ctx(): AudioContext {
    return Sound.ctx as AudioContext;
}

function destino(dest?: AudioNode | null): AudioNode {
    return dest ?? (Sound.master as GainNode);
}

interface OpcionesTono {
    vol?: number;
    decay?: number;
    type?: OscillatorType;
    attack?: number;
    dest?: AudioNode | null;
}

export function tone(
    freq: number,
    t: number,
    {
        vol = 0.2,
        decay = 1,
        type = 'sine',
        attack = 0.004,
        dest,
    }: OpcionesTono = {},
): void {
    const osc = ctx().createOscillator();
    osc.type = type;
    osc.frequency.value = freq;
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(0, t);
    gain.gain.linearRampToValueAtTime(vol, t + attack);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + decay);
    osc.connect(gain);
    gain.connect(destino(dest));
    osc.start(t);
    osc.stop(t + decay + 0.05);
}

export function bell(
    freq: number,
    t: number,
    vol = 0.25,
    decay = 1.4,
    dest?: AudioNode | null,
): void {
    (
        [
            [1, 1],
            [2.756, 0.45],
            [5.404, 0.22],
            [8.93, 0.08],
        ] as const
    ).forEach(([ratio, amp], i) =>
        tone(freq * ratio, t, {
            vol: vol * amp,
            decay: decay * (1 - i * 0.18),
            dest,
        }),
    );
}

export function glock(
    freq: number,
    t: number,
    vol = 0.22,
    dest?: AudioNode | null,
): void {
    tone(freq, t, { vol, decay: 0.9, dest });
    tone(freq * 2, t, { vol: vol * 0.35, decay: 0.5, dest });
    tone(freq * 3.01, t, { vol: vol * 0.12, decay: 0.25, dest });
}

let ruidoBlanco: AudioBuffer | null = null;

function ruido(): AudioBuffer {
    if (!ruidoBlanco || ruidoBlanco.sampleRate !== ctx().sampleRate) {
        ruidoBlanco = ctx().createBuffer(1, ctx().sampleRate, ctx().sampleRate);
        const datos = ruidoBlanco.getChannelData(0);
        for (let i = 0; i < datos.length; i++) datos[i] = Math.random() * 2 - 1;
    }

    return ruidoBlanco;
}

interface OpcionesRuido {
    freq?: number;
    q?: number;
    vol?: number;
    decay?: number;
    type?: BiquadFilterType;
    dest?: AudioNode | null;
}

export function noiseHit(
    t: number,
    {
        freq = 6000,
        q = 5,
        vol = 0.15,
        decay = 0.08,
        type = 'bandpass',
        dest,
    }: OpcionesRuido = {},
): void {
    const src = ctx().createBufferSource();
    src.buffer = ruido();
    const filter = ctx().createBiquadFilter();
    filter.type = type;
    filter.frequency.value = freq;
    filter.Q.value = q;
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(vol, t);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + decay);
    src.connect(filter);
    filter.connect(gain);
    gain.connect(destino(dest));
    src.start(t, Math.random() * 0.5);
    src.stop(t + decay + 0.02);
}

export function sleighHit(
    t: number,
    vol = 0.12,
    dest?: AudioNode | null,
): void {
    noiseHit(t, { freq: azar(6500, 9000), q: 8, vol, decay: 0.09, dest });
    [3150, 4420, 5870].forEach((f) =>
        tone(f * azar(0.98, 1.02), t, { vol: vol * 0.25, decay: 0.12, dest }),
    );
}

export function sleighShake(
    t: number,
    duration: number,
    rate: number,
    vol: number,
    dest?: AudioNode | null,
): void {
    const golpes = Math.floor(duration * rate);
    for (let i = 0; i < golpes; i++)
        sleighHit(t + i / rate + azar(-0.012, 0.012), vol * azar(0.7, 1), dest);
}

export function whoosh(
    t: number,
    duration = 0.8,
    from = 300,
    to = 4000,
    vol = 0.18,
    dest?: AudioNode | null,
): void {
    const src = ctx().createBufferSource();
    src.buffer = ruido();
    src.loop = true;
    const filter = ctx().createBiquadFilter();
    filter.type = 'bandpass';
    filter.Q.value = 1.2;
    filter.frequency.setValueAtTime(from, t);
    filter.frequency.exponentialRampToValueAtTime(to, t + duration);
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(vol, t + duration * 0.7);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + duration);
    src.connect(filter);
    filter.connect(gain);
    gain.connect(destino(dest));
    src.start(t);
    src.stop(t + duration + 0.05);
}

export function pop(t: number): void {
    noiseHit(t, { freq: 900, q: 0.8, vol: 0.5, decay: 0.12, type: 'lowpass' });
    const osc = ctx().createOscillator();
    osc.frequency.setValueAtTime(420, t);
    osc.frequency.exponentialRampToValueAtTime(90, t + 0.15);
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(0.35, t);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
    osc.connect(gain);
    gain.connect(destino());
    osc.start(t);
    osc.stop(t + 0.2);
}

export function thunk(t: number, vol = 0.35): void {
    noiseHit(t, { freq: 260, q: 0.7, vol, decay: 0.09, type: 'lowpass' });
    tone(95, t, { vol: (vol / 0.35) * 0.25, decay: 0.18 });
}

export function sparkles(t: number, count = 14): void {
    for (let i = 0; i < count; i++)
        tone(azar(2400, 5200), t + i * 0.045 + azar(0, 0.03), {
            vol: 0.05,
            decay: 0.25,
        });
}

export function chord(freqs: number[], t: number, vol = 0.14): void {
    freqs.forEach((f) => bell(f, t, vol, 2.2));
}

const NOTA = { C5: 523.25, D5: 587.33, E5: 659.25, G5: 783.99 } as const;

/** Estribillo de Jingle Bells (1857, dominio público) en glockenspiel. */
export function jingleMelody(t: number, beat = 0.3): void {
    const secuencia: [keyof typeof NOTA, number][] = [
        ['E5', 1],
        ['E5', 1],
        ['E5', 2],
        ['E5', 1],
        ['E5', 1],
        ['E5', 2],
        ['E5', 1],
        ['G5', 1],
        ['C5', 1.5],
        ['D5', 0.5],
        ['E5', 4],
    ];
    let momento = t;
    secuencia.forEach(([nota, tiempos]) => {
        glock(NOTA[nota], momento, 0.2);
        momento += tiempos * beat;
    });
    chord([261.63, 329.63, 392], t, 0.04);
    chord([261.63, 329.63, 392, 523.25], t + 12 * beat, 0.05);
}

/** Un ruido continuo (viento, aire, matraca) que la escena regula y detiene. */
export interface BucleDeRuido {
    set(vol: number, freq?: number): void;
    stop(): void;
}

interface OpcionesBucle {
    type?: BiquadFilterType;
    freq?: number;
    q?: number;
}

/** Ruido continuo filtrado. `null` si todavía no hay sonido habilitado en la página. */
export function noiseLoop(
    { type = 'bandpass', freq = 800, q = 0.7 }: OpcionesBucle = {},
    dest?: AudioNode | null,
): BucleDeRuido | null {
    if (!Sound.ctx || !Sound.master) return null;

    const src = ctx().createBufferSource();
    src.buffer = ruido();
    src.loop = true;
    const filter = ctx().createBiquadFilter();
    filter.type = type;
    filter.frequency.value = freq;
    filter.Q.value = q;
    const gain = ctx().createGain();
    gain.gain.value = 0;
    src.connect(filter);
    filter.connect(gain);
    gain.connect(destino(dest));
    src.start();
    let detenido = false;

    return {
        set(vol, f) {
            if (detenido) return;
            const ahora = ctx().currentTime;
            gain.gain.setTargetAtTime(vol, ahora, 0.12);
            if (f) filter.frequency.setTargetAtTime(f, ahora, 0.15);
        },
        stop() {
            if (detenido) return;
            detenido = true;
            const ahora = ctx().currentTime;
            gain.gain.setTargetAtTime(0, ahora, 0.08);
            src.stop(ahora + 0.6);
            setTimeout(() => gain.disconnect(), 900);
        },
    };
}

/** Fanfarria corta de cuatro notas y un acorde, para la revelación. */
export function fanfare(
    t: number,
    root = 523.25,
    vol = 0.12,
    dest?: AudioNode | null,
): void {
    const notas = [1, 1.26, 1.498, 2];
    notas.forEach((m, i) =>
        tone(root * m, t + i * 0.085, {
            vol,
            decay: 0.45,
            type: 'triangle',
            dest,
        }),
    );
    notas.forEach((m) =>
        tone(root * m, t + 0.36, {
            vol: vol * 0.7,
            decay: 1.8,
            type: 'triangle',
            dest,
        }),
    );
    sparkles(t + 0.36, 12);
}

/** Golpe seco de madera contra madera. */
export function clack(t: number, vol = 0.12, dest?: AudioNode | null): void {
    noiseHit(t, { freq: azar(1800, 2600), q: 4, vol, decay: 0.04, dest });
    tone(azar(900, 1300), t, {
        vol: vol * 0.35,
        decay: 0.05,
        type: 'triangle',
        dest,
    });
}

/** Tic de reloj. */
export function tick(t: number, high = true, dest?: AudioNode | null): void {
    noiseHit(t, {
        freq: high ? 3800 : 2600,
        q: 6,
        vol: 0.2,
        decay: 0.035,
        dest,
    });
}

/** Campanada grave de la torre. */
export function dong(t: number, vol = 0.3, dest?: AudioNode | null): void {
    bell(196, t, vol, 3.2, dest);
    bell(392, t, vol * 0.4, 2.2, dest);
}

/** Estruendo de un fuego artificial. */
export function boom(t: number, vol = 0.5, dest?: AudioNode | null): void {
    noiseHit(t, { freq: 180, q: 0.5, vol, decay: 0.9, type: 'lowpass', dest });
    const osc = ctx().createOscillator();
    osc.frequency.setValueAtTime(110, t);
    osc.frequency.exponentialRampToValueAtTime(38, t + 0.6);
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(vol * 0.7, t);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.8);
    osc.connect(gain);
    gain.connect(destino(dest));
    osc.start(t);
    osc.stop(t + 0.85);
}

/** Chisporroteo de las chispas que caen. */
export function crackle(
    t: number,
    count = 18,
    vol = 0.08,
    dest?: AudioNode | null,
): void {
    for (let i = 0; i < count; i++)
        noiseHit(t + azar(0, 0.7), {
            freq: azar(2500, 6000),
            q: 3,
            vol: vol * azar(0.5, 1),
            decay: 0.03,
            dest,
        });
}

/** Silbido de un cohete que sube. */
export function whistle(
    t: number,
    duration = 0.7,
    vol = 0.06,
    dest?: AudioNode | null,
): void {
    const osc = ctx().createOscillator();
    osc.frequency.setValueAtTime(900, t);
    osc.frequency.exponentialRampToValueAtTime(2600, t + duration);
    const gain = ctx().createGain();
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(vol, t + 0.08);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + duration);
    osc.connect(gain);
    gain.connect(destino(dest));
    osc.start(t);
    osc.stop(t + duration + 0.05);
}
