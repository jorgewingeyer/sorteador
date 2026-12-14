import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { postJson } from './http';
import { mensajeDeErrorHttp, SIN_CONEXION } from './mensajes';

const FALLBACK = 'No se pudo iniciar el sorteo.';
const SESION_VENCIDA = mensajeDeErrorHttp(419, false);

const fetchMock = vi.fn<typeof fetch>();

function responder(status: number, body: unknown): void {
    const contenido = typeof body === 'string' ? body : JSON.stringify(body);

    fetchMock.mockResolvedValue(new Response(contenido, { status }));
}

function enviar(): Promise<unknown> {
    return postJson(
        '/api/sorteo/iniciar',
        { instancia_sorteo_id: 7 },
        FALLBACK,
    );
}

async function rechazaCon(mensaje: string | null): Promise<void> {
    await expect(enviar()).rejects.toMatchObject({ message: mensaje });
}

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('document', { cookie: 'otra=1; XSRF-TOKEN=abc%3D123' });
});

afterEach(() => {
    vi.unstubAllGlobals();
    fetchMock.mockReset();
});

describe('postJson', () => {
    it('envía el JSON con la cookie XSRF y devuelve la respuesta', async () => {
        responder(200, { status: 'ok', turno: 't-1' });

        await expect(enviar()).resolves.toEqual({ status: 'ok', turno: 't-1' });

        const [url, opciones] = fetchMock.mock.calls[0];
        expect(url).toBe('/api/sorteo/iniciar');
        expect(opciones).toMatchObject({
            method: 'POST',
            credentials: 'same-origin',
            body: JSON.stringify({ instancia_sorteo_id: 7 }),
        });
        expect(opciones?.headers).toMatchObject({
            Accept: 'application/json',
            'X-XSRF-TOKEN': 'abc=123',
        });
    });

    it('avisa que no hay conexión cuando fetch falla', async () => {
        fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));

        await rechazaCon(SIN_CONEXION);
    });

    it.each([422, 409, 500])(
        'muestra el motivo del servidor con { status: "error" } y código %i',
        async (status) => {
            responder(status, {
                status: 'error',
                message: 'La instancia ya está finalizada.',
            });

            await rechazaCon('La instancia ya está finalizada.');
        },
    );

    it.each([
        [500, { message: 'Server Error' }],
        [500, '<!DOCTYPE html><html><body>Server Error</body></html>'],
        [502, 'Bad Gateway'],
        [503, { message: 'Service Unavailable' }],
        [500, { status: 'error', message: '   ' }],
    ])(
        'usa el texto de respaldo ante un error %i del servidor sin motivo',
        async (status, body) => {
            responder(status, body);

            await rechazaCon(FALLBACK);
        },
    );

    it.each([
        [401, { message: 'Unauthenticated.' }],
        [419, { message: 'CSRF token mismatch.' }],
    ])('pide recargar cuando la sesión venció (%i)', async (status, body) => {
        responder(status, body);

        await rechazaCon(SESION_VENCIDA);
    });

    it.each([
        [403, { message: 'This action is unauthorized.' }],
        [404, { message: 'No query results for model.' }],
        [413, ''],
        [429, { message: 'Too Many Attempts.' }],
    ])(
        'traduce la respuesta %i con el aviso del panel',
        async (status, body) => {
            responder(status, body);

            await rechazaCon(mensajeDeErrorHttp(status, false));
        },
    );

    it('muestra el primer error de validación', async () => {
        responder(422, {
            message: 'El campo instancia es obligatorio. (y 1 error más)',
            errors: {
                instancia_sorteo_id: ['El campo instancia es obligatorio.'],
                turno: ['El campo turno es obligatorio.'],
            },
        });

        await rechazaCon('El campo instancia es obligatorio.');
    });

    it('muestra el campo error de una respuesta 400', async () => {
        responder(400, { error: 'No hay ganadores para resetear.' });

        await rechazaCon('No hay ganadores para resetear.');
    });

    it('usa el texto de respaldo si un 4xx no trae explicación', async () => {
        responder(400, '');

        await rechazaCon(FALLBACK);
    });

    it('usa el texto de respaldo si una respuesta exitosa no es JSON', async () => {
        responder(200, '<html></html>');

        await rechazaCon(FALLBACK);
    });
});
