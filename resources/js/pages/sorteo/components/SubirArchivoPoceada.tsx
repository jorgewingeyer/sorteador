import { Button } from '@/components/ui/button';
import { mostrarError } from '@/lib/mensajes';
import { cn } from '@/lib/utils';
import sorteoRoutes from '@/routes/sorteo';
import { router, useForm } from '@inertiajs/react';
import { FileText, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    problemaDelArchivo,
    tamanoLegible,
    tamanoMaximo,
} from '../utils/archivos-poceada';
import { comprimirArchivo } from '../utils/comprimir';

interface SubirArchivoPoceadaProps {
    sorteoId: number;
    maxUploadKb: number;
    /** Hay un archivo en proceso o por confirmar: no se puede subir otro. */
    bloqueado: boolean;
}

export const SUBIDA_INTERRUMPIDA =
    'La subida del archivo se interrumpió antes de terminar: vuelve a subirlo.';

export const SALIR_DURANTE_LA_SUBIDA =
    'El archivo todavía se está subiendo. Si sigues, la subida se cancela y hay que volver a empezar. ¿Quieres cancelarla?';

/**
 * Subida del archivo .txt de un día, con su barra de progreso. Antes de enviarlo se comprime con gzip
 * (comprimirArchivo). Mientras sube, otra acción o un enlace de la página la cancelarían (Inertia
 * atiende una visita a la vez): se pide confirmarlo antes, y lo mismo al cerrar o recargar la pestaña.
 * Si igual se interrumpe, se avisa.
 */
export default function SubirArchivoPoceada({
    sorteoId,
    maxUploadKb,
    bloqueado,
}: SubirArchivoPoceadaProps) {
    const {
        data,
        setData,
        post,
        progress,
        processing,
        errors,
        reset,
        clearErrors,
        setError,
        transform,
    } = useForm<{ file: File | null }>({ file: null });
    const [arrastrando, setArrastrando] = useState(false);
    const [comprimiendo, setComprimiendo] = useState(false);
    const ocupado = comprimiendo || processing;

    useEffect(() => {
        if (!processing) {
            return;
        }

        const avisarAlCerrar = (evento: BeforeUnloadEvent) => {
            evento.preventDefault();
        };

        // Las consultas periódicas (asíncronas) no interrumpen la subida; cualquier otra visita sí
        const dejarDeVigilar = router.on('before', (evento) => {
            if (evento.detail.visit.async) {
                return;
            }

            if (!window.confirm(SALIR_DURANTE_LA_SUBIDA)) {
                evento.preventDefault();
            }
        });

        window.addEventListener('beforeunload', avisarAlCerrar);

        return () => {
            dejarDeVigilar();
            window.removeEventListener('beforeunload', avisarAlCerrar);
        };
    }, [processing]);

    const elegir = (archivo: File | undefined) => {
        if (!archivo) {
            return;
        }

        const problema = problemaDelArchivo(archivo, maxUploadKb);

        if (problema) {
            setData('file', null);
            setError('file', problema);

            return;
        }

        clearErrors();
        setData('file', archivo);
    };

    const arrastrar = (evento: React.DragEvent) => {
        evento.preventDefault();
        evento.stopPropagation();
        setArrastrando(
            evento.type === 'dragenter' || evento.type === 'dragover',
        );
    };

    const soltar = (evento: React.DragEvent) => {
        evento.preventDefault();
        evento.stopPropagation();
        setArrastrando(false);
        elegir(evento.dataTransfer.files?.[0]);
    };

    const subir = async (evento: React.FormEvent) => {
        evento.preventDefault();

        if (!data.file || ocupado) {
            return;
        }

        setComprimiendo(true);
        const archivo = await comprimirArchivo(data.file);
        setComprimiendo(false);

        transform((datos) => ({ ...datos, file: archivo }));
        post(sorteoRoutes.poceada.importar.url(sorteoId), {
            preserveScroll: true,
            onSuccess: () => reset('file'),
            onCancel: () => {
                setError('file', SUBIDA_INTERRUMPIDA);
                mostrarError(SUBIDA_INTERRUMPIDA);
            },
        });
    };

    if (bloqueado && !processing) {
        return (
            <div className="rounded-lg border border-dashed px-4 py-3 text-sm text-muted-foreground">
                Para subir otro archivo, espera a que termine de procesarse el
                actual y confírmalo o descártalo.
            </div>
        );
    }

    return (
        <form onSubmit={subir} className="space-y-3">
            {data.file ? (
                <div className="flex flex-wrap items-center gap-3 rounded-lg border px-4 py-3">
                    <FileText className="size-6 shrink-0 text-primary" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium">
                            {data.file.name}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {tamanoLegible(data.file.size)}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Quitar el archivo"
                        disabled={ocupado}
                        onClick={() => {
                            setData('file', null);
                            clearErrors();
                        }}
                    >
                        <X />
                    </Button>
                    <Button type="submit" disabled={ocupado}>
                        {comprimiendo
                            ? 'Comprimiendo...'
                            : processing
                              ? 'Subiendo...'
                              : 'Subir archivo'}
                    </Button>
                </div>
            ) : (
                <label
                    htmlFor="archivo-poceada"
                    className={cn(
                        'flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed px-4 text-center transition-colors',
                        arrastrando
                            ? 'border-primary bg-primary/5'
                            : 'border-muted-foreground/25 hover:bg-muted/50',
                        errors.file && 'border-destructive/50 bg-destructive/5',
                    )}
                    onDragEnter={arrastrar}
                    onDragLeave={arrastrar}
                    onDragOver={arrastrar}
                    onDrop={soltar}
                >
                    <span className="text-sm text-muted-foreground">
                        <span className="font-semibold">
                            Haz clic para elegir el archivo
                        </span>{' '}
                        o arrástralo aquí
                    </span>
                    <span className="text-xs text-muted-foreground">
                        Texto .txt (máx. {tamanoMaximo(maxUploadKb)})
                    </span>
                </label>
            )}
            <input
                id="archivo-poceada"
                type="file"
                className="sr-only"
                accept=".txt,text/plain"
                disabled={ocupado}
                onChange={(evento) => {
                    elegir(evento.target.files?.[0]);
                    // Permite volver a elegir el mismo archivo
                    evento.target.value = '';
                }}
            />

            {errors.file && (
                <p
                    role="alert"
                    className="text-sm font-medium text-red-700 dark:text-red-400"
                >
                    {errors.file}
                </p>
            )}

            {progress && (
                <div
                    role="progressbar"
                    aria-label="Subida del archivo"
                    aria-valuenow={progress.percentage ?? 0}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    className="space-y-1"
                >
                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full bg-primary transition-all duration-300"
                            style={{ width: `${progress.percentage ?? 0}%` }}
                        />
                    </div>
                    <p className="text-right text-xs text-muted-foreground">
                        {progress.percentage ?? 0}%
                    </p>
                </div>
            )}
        </form>
    );
}
