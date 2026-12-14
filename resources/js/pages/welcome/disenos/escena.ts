/** Lo que una escena necesita saber al montarse. */
export interface OpcionesEscena {
    /** Cifras del cartón más largo del sorteo: define cuántas esferas o lamparitas se preparan. */
    cifras: number;
    /** La escena dejó de poder mostrarse (por ejemplo, se perdió la placa de video): la pantalla pasa al Clásico. */
    alFallar?: (error: unknown) => void;
}

/**
 * Parte visual de un diseño festivo. El flujo del sorteo la maneja: la escena nunca muestra
 * un número hasta que `revelar` le entrega el que devolvió el servidor.
 */
export interface Escena {
    montar(raiz: HTMLElement, opciones: OpcionesEscena): void;
    /** 3, 2, 1 y 0 (¡YA!). En 0 empieza la espera, que se repite hasta tener el resultado. */
    cuenta(valor: number): void;
    /** Resuelve al terminar la revelación, con el número a la vista. */
    revelar(carton: string): Promise<void>;
    /** Libera todo, incluido el contexto WebGL. */
    desmontar(): void;
    /** Solo escenas 3D: baja la carga en un equipo lento. Se llama en reposo. */
    aliviar?(): void;
}

export type FabricaDeEscena = () => Escena;
