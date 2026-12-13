import { describe, expect, it } from 'vitest';
import {
    agregarMensaje,
    escucharMensajes,
    mensajeDeErrorHttp,
    mostrarError,
    mostrarExito,
    type Mensaje,
} from './mensajes';

const mensaje = (
    id: number,
    tipo: Mensaje['tipo'],
    texto: string,
): Mensaje => ({ id, tipo, texto });

describe('escucharMensajes', () => {
    it('entrega cada aviso publicado mientras se escucha', () => {
        const recibidos: Mensaje[] = [];
        const dejar = escucharMensajes((nuevo) => recibidos.push(nuevo));

        mostrarExito('Diaria eliminada correctamente.');
        mostrarError('No se pudo quitar el premio.');
        dejar();
        mostrarExito('No llega.');

        expect(recibidos.map(({ tipo, texto }) => [tipo, texto])).toEqual([
            ['exito', 'Diaria eliminada correctamente.'],
            ['error', 'No se pudo quitar el premio.'],
        ]);
        expect(recibidos[0].id).not.toBe(recibidos[1].id);
    });
});

describe('agregarMensaje', () => {
    it('no repite un aviso igual y lo deja como el más nuevo', () => {
        const visibles = [
            mensaje(1, 'exito', 'Guardado.'),
            mensaje(2, 'error', 'Falló.'),
        ];

        expect(
            agregarMensaje(visibles, mensaje(3, 'exito', 'Guardado.')).map(
                (m) => m.id,
            ),
        ).toEqual([2, 3]);
    });

    it('distingue un éxito de un error con el mismo texto', () => {
        expect(
            agregarMensaje(
                [mensaje(1, 'exito', 'Listo.')],
                mensaje(2, 'error', 'Listo.'),
            ),
        ).toHaveLength(2);
    });

    it('deja a la vista como mucho los tres más nuevos', () => {
        const visibles = [
            mensaje(1, 'exito', 'a'),
            mensaje(2, 'exito', 'b'),
            mensaje(3, 'exito', 'c'),
        ];

        expect(
            agregarMensaje(visibles, mensaje(4, 'exito', 'd')).map((m) => m.id),
        ).toEqual([2, 3, 4]);
    });
});

describe('mensajeDeErrorHttp', () => {
    it.each([
        [403, 'No tienes permiso para hacer esto.'],
        [
            404,
            'No se encontró lo que buscabas: puede que ya no exista. Recarga la página.',
        ],
        [413, 'El archivo es demasiado grande para subirlo.'],
        [419, 'La sesión venció: recarga la página y vuelve a intentarlo.'],
        [
            429,
            'Demasiados intentos seguidos: espera un momento y vuelve a intentarlo.',
        ],
    ])('explica el error %i también en desarrollo', (status, texto) => {
        expect(mensajeDeErrorHttp(status, true)).toBe(texto);
        expect(mensajeDeErrorHttp(status, false)).toBe(texto);
    });

    it('en producción convierte un error del servidor en un aviso', () => {
        expect(mensajeDeErrorHttp(500, false)).toContain(
            'la acción no se completó',
        );
    });

    it('en desarrollo deja la pantalla de error del servidor para depurar', () => {
        expect(mensajeDeErrorHttp(500, true)).toBeNull();
        expect(mensajeDeErrorHttp(503, true)).toBeNull();
    });

    it('da un aviso general para cualquier otro error', () => {
        expect(mensajeDeErrorHttp(400, true)).toContain(
            'la acción no se completó',
        );
    });
});
