import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { importMethod } from '@/routes/participantes';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, FileType, UploadCloud, X } from 'lucide-react';
import { useCallback, useState } from 'react';
import { IMPORT_EVENT } from './ImportLogsList';

interface CsvImportFormProps {
    initialSorteoId?: string | number | null;
    maxUploadKb: number;
    /** Zona de carga más baja, para usarla junto a otros datos. */
    compact?: boolean;
}

export default function CsvImportForm({
    initialSorteoId,
    maxUploadKb,
    compact = false,
}: CsvImportFormProps) {
    const maxUploadMb = Math.floor(maxUploadKb / 1024);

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
    } = useForm({
        file: null as File | null,
        sorteo_id: initialSorteoId ? String(initialSorteoId) : '',
    });

    const [dragActive, setDragActive] = useState(false);
    const [uploadSuccess, setUploadSuccess] = useState<string | null>(null);

    const handleFile = useCallback(
        (file: File) => {
            const isCsv =
                file.name.toLowerCase().endsWith('.csv') ||
                file.type === 'text/csv' ||
                file.type === 'application/vnd.ms-excel';

            if (!isCsv) {
                setError('file', 'Elige un archivo CSV.');
                return;
            }

            if (file.size > maxUploadKb * 1024) {
                setError(
                    'file',
                    `El archivo no debe superar los ${maxUploadMb} MB.`,
                );
                return;
            }

            setData('file', file);
            clearErrors();
            setUploadSuccess(null);
        },
        [setData, clearErrors, setError, maxUploadKb, maxUploadMb],
    );

    const handleDrag = useCallback((e: React.DragEvent) => {
        e.preventDefault();
        e.stopPropagation();
        if (e.type === 'dragenter' || e.type === 'dragover') {
            setDragActive(true);
        } else if (e.type === 'dragleave') {
            setDragActive(false);
        }
    }, []);

    const handleDrop = useCallback(
        (e: React.DragEvent) => {
            e.preventDefault();
            e.stopPropagation();
            setDragActive(false);
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                handleFile(e.dataTransfer.files[0]);
            }
        },
        [handleFile],
    );

    const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        e.preventDefault();
        if (e.target.files && e.target.files[0]) {
            handleFile(e.target.files[0]);
        }
        // Permite volver a elegir el mismo archivo después de quitarlo
        e.target.value = '';
    };

    const submitImport = (e: React.FormEvent) => {
        e.preventDefault();
        if (!data.file || !data.sorteo_id) return;

        post(importMethod.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setUploadSuccess(
                    'El archivo se ha subido correctamente. El procesamiento continuará en segundo plano.',
                );
                reset('file');
            },
            onError: () => {
                setUploadSuccess(null);
            },
            // También si falla: el intento queda en el historial
            onFinish: () => window.dispatchEvent(new CustomEvent(IMPORT_EVENT)),
        });
    };

    const removeFile = () => {
        setData('file', null);
        clearErrors();
    };

    return (
        <form onSubmit={submitImport} className="space-y-6">
            <div
                className={cn(
                    'relative flex w-full cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed transition-colors duration-200',
                    'has-[input:focus-visible]:border-ring has-[input:focus-visible]:ring-[3px] has-[input:focus-visible]:ring-ring/50',
                    compact ? 'min-h-28' : 'h-64',
                    dragActive
                        ? 'border-primary bg-primary/5'
                        : 'border-muted-foreground/25 hover:bg-muted/50',
                    errors.file ? 'border-destructive/50 bg-destructive/5' : '',
                )}
                onDragEnter={handleDrag}
                onDragLeave={handleDrag}
                onDragOver={handleDrag}
                onDrop={handleDrop}
            >
                <input
                    id="dropzone-file"
                    type="file"
                    className="sr-only"
                    accept=".csv,text/csv,application/vnd.ms-excel"
                    onChange={handleChange}
                    disabled={processing}
                />

                {!data.file ? (
                    <label
                        htmlFor="dropzone-file"
                        className={cn(
                            'flex h-full w-full cursor-pointer flex-col items-center justify-center',
                            !compact && 'pt-5 pb-6',
                        )}
                    >
                        <div
                            className={cn(
                                'mb-4 rounded-full bg-muted p-4',
                                compact && 'hidden',
                            )}
                        >
                            <UploadCloud className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <p className="mb-2 text-sm text-muted-foreground">
                            <span className="font-semibold">
                                Haz clic para subir
                            </span>{' '}
                            o arrastra y suelta
                        </p>
                        <p className="text-xs text-muted-foreground">
                            CSV (máx. {maxUploadMb} MB)
                        </p>
                    </label>
                ) : (
                    <div className="flex h-full w-full flex-col items-center justify-center p-4">
                        <div className="flex w-full max-w-md items-center gap-4 rounded-lg border bg-background p-4 shadow-sm">
                            <div className="rounded bg-primary/10 p-2">
                                <FileType className="h-8 w-8 text-primary" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {data.file.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {(data.file.size / 1024).toFixed(2)} KB
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Quitar el archivo"
                                onClick={(e) => {
                                    e.preventDefault();
                                    removeFile();
                                }}
                                disabled={processing}
                            >
                                <X className="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                )}
            </div>

            {errors.file && (
                <p className="text-sm font-medium text-red-700 dark:text-red-400">
                    {errors.file}
                </p>
            )}

            {errors.sorteo_id && (
                <p className="text-sm font-medium text-red-700 dark:text-red-400">
                    Error de Sorteo: {errors.sorteo_id}
                </p>
            )}

            {progress && (
                <div className="h-2.5 w-full rounded-full bg-muted">
                    <div
                        className="h-2.5 rounded-full bg-primary transition-all duration-300"
                        style={{ width: `${progress.percentage}%` }}
                    ></div>
                    <p className="mt-1 text-right text-xs text-muted-foreground">
                        {progress.percentage}%
                    </p>
                </div>
            )}

            {uploadSuccess && !compact && (
                <Alert className="border-green-500/50 bg-green-50 text-green-900 dark:bg-green-900/20 dark:text-green-100">
                    <CheckCircle2 className="h-4 w-4 text-green-600 dark:text-green-400" />
                    <AlertTitle>¡Éxito!</AlertTitle>
                    <AlertDescription>{uploadSuccess}</AlertDescription>
                </Alert>
            )}

            <div
                className={cn(
                    'flex justify-end',
                    compact && !data.file && 'hidden',
                )}
            >
                <Button type="submit" disabled={!data.file || processing}>
                    {processing ? 'Subiendo...' : 'Importar Inscriptos'}
                </Button>
            </div>
        </form>
    );
}
