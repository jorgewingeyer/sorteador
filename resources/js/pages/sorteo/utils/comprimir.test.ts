import { describe, expect, it } from 'vitest';
import { comprimirArchivo } from './comprimir';

const descomprimir = async (archivo: Blob): Promise<string> =>
    new Response(
        archivo.stream().pipeThrough(new DecompressionStream('gzip')),
    ).text();

describe('comprimirArchivo', () => {
    it('compresses the file with gzip keeping its name and content', async () => {
        const contenido = '1002040000123400001014107221122026101500\r\n'.repeat(
            5000,
        );
        const original = new File([contenido], 'AQP02393.txt', {
            type: 'text/plain',
        });

        const comprimido = await comprimirArchivo(original);

        expect(comprimido.name).toBe('AQP02393.txt');
        expect(comprimido.type).toBe('application/gzip');
        expect(comprimido.size).toBeLessThan(original.size / 10);
        expect(
            Array.from(
                new Uint8Array(await comprimido.arrayBuffer()).slice(0, 2),
            ),
        ).toEqual([0x1f, 0x8b]);
        expect(await descomprimir(comprimido)).toBe(contenido);
    });

    it('returns the original file when the browser cannot compress', async () => {
        const original = new File(['abc\n'], 'AQP.txt');

        expect(await comprimirArchivo(original, null)).toBe(original);
    });

    it('returns the original file when compressing fails', async () => {
        const original = new File(['abc\n'], 'AQP.txt');
        const falla = class {
            constructor() {
                throw new Error('sin memoria');
            }
        } as unknown as typeof CompressionStream;

        expect(await comprimirArchivo(original, falla)).toBe(original);
    });
});
