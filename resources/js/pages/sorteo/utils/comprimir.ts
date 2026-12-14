/**
 * Comprime el archivo con gzip antes de subirlo: un archivo de la Poceada queda en la cuarta parte y
 * sube varias veces más rápido. El servidor lo descomprime y guarda el original, con su mismo SHA-256.
 * Si el navegador no puede comprimir, devuelve el archivo tal cual: el servidor acepta los dos.
 */
export async function comprimirArchivo(
    archivo: File,
    Compresor: typeof CompressionStream | null = globalThis.CompressionStream ??
        null,
): Promise<File> {
    if (!Compresor) {
        return archivo;
    }

    try {
        const comprimido = await new Response(
            archivo.stream().pipeThrough(new Compresor('gzip')),
        ).blob();

        return new File([comprimido], archivo.name, {
            type: 'application/gzip',
            lastModified: archivo.lastModified,
        });
    } catch {
        return archivo;
    }
}
