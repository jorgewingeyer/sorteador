import { mensajeDeErrorHttp, SIN_CONEXION } from '@/lib/mensajes';

function getXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/** Respuestas con un aviso propio del panel, sin importar lo que diga el servidor. */
const ESTADOS_CON_AVISO_PROPIO = new Set([403, 404, 413, 429]);

type Respuesta = Record<string, unknown>;

function texto(valor: unknown): string | null {
    return typeof valor === 'string' && valor.trim() !== '' ? valor : null;
}

function primerErrorDeValidacion(errores: unknown): string | null {
    if (typeof errores !== 'object' || errores === null) {
        return null;
    }

    for (const mensajes of Object.values(errores)) {
        const primero = texto(Array.isArray(mensajes) ? mensajes[0] : mensajes);

        if (primero !== null) {
            return primero;
        }
    }

    return null;
}

/**
 * El texto para una respuesta fallida. Los motivos de negocio del servidor ({ status: 'error', message })
 * se muestran tal cual; los errores del servidor sin ese formato nunca, porque pueden venir en inglés o con
 * detalles internos.
 */
function mensajeDeFalla(
    status: number,
    payload: Respuesta | null,
    fallbackMessage: string,
): string {
    if (status === 401 || status === 419) {
        return mensajeDeErrorHttp(419, false) ?? fallbackMessage;
    }

    if (payload?.status === 'error' && texto(payload.message) !== null) {
        return payload.message as string;
    }

    if (ESTADOS_CON_AVISO_PROPIO.has(status)) {
        return mensajeDeErrorHttp(status, false) ?? fallbackMessage;
    }

    if (status >= 500 || payload === null) {
        return fallbackMessage;
    }

    return (
        texto(payload.error) ??
        primerErrorDeValidacion(payload.errors) ??
        texto(payload.message) ??
        fallbackMessage
    );
}

/**
 * POST con JSON contra la propia aplicación, autenticado por sesión.
 * Lanza un Error con un texto en español para el operador si no hay conexión o la respuesta no es exitosa.
 */
export async function postJson<T>(
    url: string,
    body: unknown,
    fallbackMessage: string,
): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify(body),
        });
    } catch {
        throw new Error(SIN_CONEXION);
    }

    const payload: unknown = await response.json().catch(() => null);
    const datos =
        typeof payload === 'object' && payload !== null
            ? (payload as Respuesta)
            : null;

    if (!response.ok || datos === null) {
        throw new Error(
            mensajeDeFalla(response.status, datos, fallbackMessage),
        );
    }

    return payload as T;
}
