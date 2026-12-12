import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import sorteoRoutes from '@/routes/sorteo';
import { useForm } from '@inertiajs/react';
import { FileText, X } from 'lucide-react';
import { useState } from 'react';
import { problemaDelArchivo, tamanoMaximo } from '../utils/archivos-poceada';

interface SubirArchivoPoceadaProps {
    sorteoId: number;
    maxUploadKb: number;
    /** Hay un archivo en proceso o por confirmar: no se puede subir otro. */
    bloqueado: boolean;
    onEmpezar: () => void;
    onSubido: () => void;
}

/** Subida del archivo .txt de un día, con su barra de progreso. */
export default function SubirArchivoPoceada({
    sorteoId,
    maxUploadKb,
    bloqueado,
    onEmpezar,
    onSubido,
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
    } = useForm<{ file: File | null }>({ file: null });
    const [arrastrando, setArrastrando] = useState(false);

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

    const subir = (evento: React.FormEvent) => {
        evento.preventDefault();

        if (!data.file) {
            return;
        }

        post(sorteoRoutes.poceada.importar.url(sorteoId), {
            preserveScroll: true,
            onStart: onEmpezar,
            onSuccess: () => {
                reset('file');
                onSubido();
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
                            {(data.file.size / 1024 / 1024).toLocaleString(
                                'es-AR',
                                { maximumFractionDigits: 1 },
                            )}{' '}
                            MB
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Quitar el archivo"
                        disabled={processing}
                        onClick={() => {
                            setData('file', null);
                            clearErrors();
                        }}
                    >
                        <X />
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Subiendo...' : 'Subir archivo'}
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
                disabled={processing}
                onChange={(evento) => {
                    elegir(evento.target.files?.[0]);
                    // Permite volver a elegir el mismo archivo
                    evento.target.value = '';
                }}
            />

            {errors.file && (
                <p className="text-sm font-medium text-destructive">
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
