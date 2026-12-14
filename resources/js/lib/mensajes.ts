/**
 * Avisos de resultado del panel: un cartel verde cuando una acción sale bien y uno rojo cuando no se
 * pudo completar. Cualquier parte del panel los publica; los muestra MensajesDeResultado.
 */

export type TipoDeMensaje = 'exito' | 'error';

export interface Mensaje {
    id: number;
    tipo: TipoDeMensaje;
    texto: string;
}

type Oyente = (mensaje: Mensaje) => void;

const oyentes = new Set<Oyente>();
let siguienteId = 1;

export function mostrarMensaje(tipo: TipoDeMensaje, texto: string): void {
    const mensaje = { id: siguienteId++, tipo, texto };
    oyentes.forEach((oyente) => oyente(mensaje));
}

export const mostrarExito = (texto: string): void =>
    mostrarMensaje('exito', texto);

export const mostrarError = (texto: string): void =>
    mostrarMensaje('error', texto);

/** Se suscribe a los avisos; devuelve la función para dejar de escucharlos. */
export function escucharMensajes(oyente: Oyente): () => void {
    oyentes.add(oyente);

    return () => {
        oyentes.delete(oyente);
    };
}

/** Suma un aviso a los visibles: uno igual al último no se repite y quedan como mucho los tres más nuevos. */
export function agregarMensaje(visibles: Mensaje[], nuevo: Mensaje): Mensaje[] {
    const sinRepetido = visibles.filter(
        (mensaje) =>
            mensaje.tipo !== nuevo.tipo || mensaje.texto !== nuevo.texto,
    );

    return [...sinRepetido, nuevo].slice(-3);
}

export const SIN_CONEXION =
    'No hay conexión con el servidor: revisa la red y vuelve a intentarlo.';

/**
 * El aviso para una respuesta de error del servidor que no es de validación, o null si conviene dejar la
 * pantalla de error de Laravel: en desarrollo, un error del servidor muestra el detalle para depurarlo.
 */
export function mensajeDeErrorHttp(
    status: number,
    enDesarrollo: boolean,
): string | null {
    switch (status) {
        case 403:
            return 'No tienes permiso para hacer esto.';
        case 404:
            return 'No se encontró lo que buscabas: puede que ya no exista. Recarga la página.';
        case 413:
            return 'El archivo es demasiado grande para subirlo.';
        case 419:
            return 'La sesión venció: recarga la página y vuelve a intentarlo.';
        case 429:
            return 'Demasiados intentos seguidos: espera un momento y vuelve a intentarlo.';
    }

    if (status >= 500 && enDesarrollo) {
        return null;
    }

    return 'Ocurrió un error y la acción no se completó. Vuelve a intentarlo y, si sigue pasando, avisa al administrador.';
}
