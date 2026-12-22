import * as THREE from 'three';

/** Gravedad de la escena: más suave que la real, para que la tapa se vea volar. */
export const GRAVEDAD = 14;
/** La nieve amortigua: la tapa rebota poco y se balancea antes de quedar quieta. */
const REBOTE = 0.4;
/** Por debajo de esta velocidad de choque ya no rebota, y se asienta sin temblar. */
const CHOQUE_SIN_REBOTE = 1;
const ROCE = 0.6;
/** Freno de la nieve mientras la tapa la toca, por segundo. */
const FRENO_LINEAL = 1.5;
const FRENO_ANGULAR = 2.5;
const SUBPASOS = 8;
/** Velocidades que, sostenidas durante `QUIETA_SEGUNDOS`, dan la tapa por quieta. */
const QUIETA_LINEAL = 0.06;
const QUIETA_ANGULAR = 0.1;
const QUIETA_SEGUNDOS = 0.4;
/** Pase lo que pase, a los 8 s deja de calcularse. */
const VUELO_MAXIMO = 8;

/** Medidas de la tapa del regalo; su origen es el centro de su borde de abajo. */
export const MEDIDAS_TAPA = { ancho: 2.18, alto: 0.42, fondo: 2.18 } as const;

export interface Lanzamiento {
    /** Posición del origen de la tapa al saltar, en el mundo. */
    posicion: THREE.Vector3;
    orientacion: THREE.Quaternion;
    /** Dónde tiene que caer su centro. */
    destino: { x: number; z: number };
    /** Velocidad vertical de salida. */
    subida: number;
    /** Giro sobre su propio eje vertical, en radianes por segundo. */
    giroPropio: number;
    /** Inclinación con que llega: apoya primero el borde de atrás y se acuesta. */
    inclinacionAlCaer: number;
}

export interface Golpe {
    /** Velocidad del choque contra el suelo. */
    fuerza: number;
    /** Punto de la tapa que golpeó, en el mundo. */
    punto: THREE.Vector3;
}

const ARRIBA = new THREE.Vector3(0, 1, 0);

/**
 * La tapa como un cuerpo rígido: sale despedida, da una vuelta en el aire, cae sobre la nieve,
 * rebota apenas, se balancea y queda quieta. Choca con el suelo por sus esquinas y por el moño.
 */
export class TapaVoladora {
    /** Centro de masa, en el mundo. */
    readonly centro = new THREE.Vector3();
    readonly orientacion = new THREE.Quaternion();
    readonly velocidad = new THREE.Vector3();
    /** Momento angular respecto del centro de masa. */
    private readonly momento = new THREE.Vector3();
    private readonly inerciaInversa: THREE.Vector3;
    private readonly inercia: THREE.Vector3;
    /** Centro de masa respecto del origen de la tapa. */
    private readonly centroLocal: THREE.Vector3;
    private readonly puntos: readonly THREE.Vector3[];
    private tiempo = 0;
    private quietaHace = 0;
    /** Ya tocó el suelo alguna vez. */
    aterrizo = false;
    quieta = false;

    private readonly inversa = new THREE.Quaternion();
    private readonly omega = new THREE.Vector3();
    private readonly r = new THREE.Vector3();
    private readonly v = new THREE.Vector3();
    private readonly a = new THREE.Vector3();
    private readonly b = new THREE.Vector3();

    constructor(
        medidas: { ancho: number; alto: number; fondo: number },
        puntos: readonly THREE.Vector3[],
        centroLocal: THREE.Vector3,
    ) {
        const { ancho: w, alto: h, fondo: d } = medidas;
        // Inercia de una caja maciza de masa 1
        this.inercia = new THREE.Vector3(
            (h * h + d * d) / 12,
            (w * w + d * d) / 12,
            (w * w + h * h) / 12,
        );
        this.inerciaInversa = new THREE.Vector3(1, 1, 1).divide(this.inercia);
        this.puntos = puntos;
        this.centroLocal = centroLocal;
    }

    /** Calcula la salida para que la tapa caiga en `destino` después de una vuelta completa. */
    lanzar(lanzamiento: Lanzamiento): void {
        const { inclinacionAlCaer: inclinacion, subida } = lanzamiento;
        this.orientacion.copy(lanzamiento.orientacion);
        this.centro
            .copy(this.centroLocal)
            .applyQuaternion(this.orientacion)
            .add(lanzamiento.posicion);

        // Altura del centro cuando el borde de atrás toca la nieve
        const apoyo =
            this.centroLocal.y * Math.cos(inclinacion) +
            (MEDIDAS_TAPA.ancho / 2) * Math.sin(inclinacion);
        const vuelo =
            (subida +
                Math.sqrt(
                    subida * subida + 2 * GRAVEDAD * (this.centro.y - apoyo),
                )) /
            GRAVEDAD;
        const dx = lanzamiento.destino.x - this.centro.x;
        const dz = lanzamiento.destino.z - this.centro.z;
        this.velocidad.set(dx / vuelo, subida, dz / vuelo);

        // Vuelta hacia adelante: el borde delantero baja primero y llega un poco levantado
        const distancia = Math.hypot(dx, dz) || 1;
        const giro = new THREE.Vector3(dz, 0, -dx)
            .divideScalar(distancia)
            .multiplyScalar((Math.PI * 2 - inclinacion) / vuelo);
        giro.y += lanzamiento.giroPropio;
        this.enMundo(giro, this.inercia, this.momento);

        this.tiempo = 0;
        this.quietaHace = 0;
        this.aterrizo = false;
        this.quieta = false;
    }

    /** Avanza `dt` segundos. Devuelve el golpe más fuerte contra el suelo, si lo hubo. */
    avanzar(dt: number): Golpe | null {
        if (this.quieta) return null;

        let golpe: Golpe | null = null;
        const h = dt / SUBPASOS;
        for (let paso = 0; paso < SUBPASOS; paso++) {
            this.velocidad.y -= GRAVEDAD * h;
            this.centro.addScaledVector(this.velocidad, h);
            this.girar(h);
            const choque = this.apoyar(h);
            if (choque && (!golpe || choque.fuerza > golpe.fuerza))
                golpe = choque;
        }

        this.tiempo += dt;
        const angular = this.enMundo(
            this.momento,
            this.inerciaInversa,
            this.omega,
        ).length();
        const lenta =
            this.velocidad.length() < QUIETA_LINEAL && angular < QUIETA_ANGULAR;
        this.quietaHace = this.aterrizo && lenta ? this.quietaHace + dt : 0;
        if (this.quietaHace >= QUIETA_SEGUNDOS || this.tiempo >= VUELO_MAXIMO)
            this.quieta = true;

        return golpe;
    }

    /** Pone el objeto de la tapa donde está el cuerpo. */
    ubicar(objeto: THREE.Object3D): void {
        objeto.quaternion.copy(this.orientacion);
        objeto.position
            .copy(this.centroLocal)
            .applyQuaternion(this.orientacion)
            .negate()
            .add(this.centro);
    }

    /** Altura del punto de apoyo más bajo. */
    alturaMinima(): number {
        return Math.min(...this.puntos.map((punto) => this.enElMundo(punto).y));
    }

    /** Un punto de la tapa, en el mundo. */
    enElMundo(punto: THREE.Vector3): THREE.Vector3 {
        return punto
            .clone()
            .sub(this.centroLocal)
            .applyQuaternion(this.orientacion)
            .add(this.centro);
    }

    /** `destino` = R · diag(`diagonal`) · Rᵀ · `vector`, con R la orientación de la tapa. */
    private enMundo(
        vector: THREE.Vector3,
        diagonal: THREE.Vector3,
        destino: THREE.Vector3,
    ): THREE.Vector3 {
        this.inversa.copy(this.orientacion).invert();

        return destino
            .copy(vector)
            .applyQuaternion(this.inversa)
            .multiply(diagonal)
            .applyQuaternion(this.orientacion);
    }

    private girar(h: number): void {
        const w = this.enMundo(this.momento, this.inerciaInversa, this.omega);
        const q = this.orientacion;
        const m = 0.5 * h;
        q.set(
            q.x + m * (w.x * q.w + w.y * q.z - w.z * q.y),
            q.y + m * (w.y * q.w + w.z * q.x - w.x * q.z),
            q.z + m * (w.z * q.w + w.x * q.y - w.y * q.x),
            q.w - m * (w.x * q.x + w.y * q.y + w.z * q.z),
        ).normalize();
    }

    /** Impulsos de choque y de roce en cada punto que se hundió en la nieve. */
    private apoyar(h: number): Golpe | null {
        let hundido = 0;
        let golpe: Golpe | null = null;
        for (const punto of this.puntos) {
            const r = this.r
                .copy(punto)
                .sub(this.centroLocal)
                .applyQuaternion(this.orientacion);
            const altura = this.centro.y + r.y;
            if (altura >= 0) continue;

            hundido = Math.min(hundido, altura);
            this.aterrizo = true;
            const vp = this.velocidadEn(r);
            if (vp.y >= 0) continue;

            const choque = -vp.y;
            const rebote = choque > CHOQUE_SIN_REBOTE ? REBOTE : 0;
            const j = ((1 + rebote) * choque) / this.resistencia(r, ARRIBA);
            this.empujar(r, this.a.copy(ARRIBA).multiplyScalar(j));

            const vt = this.velocidadEn(r).setY(0);
            const deslizamiento = vt.length();
            if (deslizamiento > 1e-5) {
                const t = vt.divideScalar(deslizamiento);
                const jt = Math.min(
                    deslizamiento / this.resistencia(r, t),
                    ROCE * j,
                );
                this.empujar(r, this.a.copy(t).multiplyScalar(-jt));
            }

            if (!golpe || choque > golpe.fuerza)
                golpe = {
                    fuerza: choque,
                    punto: r.clone().add(this.centro),
                };
        }

        if (hundido < 0) {
            this.centro.y -= hundido;
            this.velocidad.multiplyScalar(1 - FRENO_LINEAL * h);
            this.momento.multiplyScalar(1 - FRENO_ANGULAR * h);
        }

        return golpe;
    }

    /** Velocidad del punto a distancia `r` del centro de masa. */
    private velocidadEn(r: THREE.Vector3): THREE.Vector3 {
        const w = this.enMundo(this.momento, this.inerciaInversa, this.omega);

        return this.v.crossVectors(w, r).add(this.velocidad);
    }

    /** Cuánto se resiste el punto a moverse en la dirección `n` (inversa de la masa efectiva). */
    private resistencia(r: THREE.Vector3, n: THREE.Vector3): number {
        const rn = this.b.crossVectors(r, n);
        const giro = this.enMundo(rn, this.inerciaInversa, this.b);

        return 1 + n.dot(giro.cross(r));
    }

    private empujar(r: THREE.Vector3, impulso: THREE.Vector3): void {
        this.velocidad.add(impulso);
        this.momento.add(this.b.crossVectors(r, impulso));
    }
}

/** La tapa del regalo: choca por sus ocho esquinas y por lo alto del moño. */
export function crearTapaVoladora(): TapaVoladora {
    const { ancho, alto, fondo } = MEDIDAS_TAPA;
    const puntos: THREE.Vector3[] = [];
    for (const x of [-ancho / 2, ancho / 2])
        for (const y of [0, alto])
            for (const z of [-fondo / 2, fondo / 2])
                puntos.push(new THREE.Vector3(x, y, z));
    puntos.push(
        new THREE.Vector3(0.55, 0.9, 0),
        new THREE.Vector3(-0.55, 0.9, 0),
        new THREE.Vector3(0, 0.88, 0.55),
        new THREE.Vector3(0, 0.88, -0.55),
        new THREE.Vector3(0, 0.66, 0),
    );

    return new TapaVoladora(
        MEDIDAS_TAPA,
        puntos,
        new THREE.Vector3(0, 0.33, 0),
    );
}
