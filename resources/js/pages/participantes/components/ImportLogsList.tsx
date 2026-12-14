import PageSection from '@/components/PageSection';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { EstadoDeImportacion } from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { es } from 'date-fns/locale';
import { AlertCircle } from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { badgeDeEstado } from '../utils/estado-importacion';

interface ImportLogMatch {
    sorteo_id: number;
    dni: string;
    carton_number: string;
}

interface ImportLogDebugEntry {
    type?: 'duplicate' | 'validation' | 'exception';
    line?: number;
    original_line?: number;
    error: string;
    match?: ImportLogMatch;
}

const ENTRY_LABELS: Record<NonNullable<ImportLogDebugEntry['type']>, string> = {
    duplicate: 'Descartado por duplicado',
    validation: 'Descartado por validación',
    exception: 'Error',
};

interface ImportLog {
    id: number;
    status: EstadoDeImportacion;
    file_name: string;
    file_size: number;
    sha256?: string | null;
    total_rows: number;
    imported_rows: number;
    skipped_rows: number;
    created_at: string;
    user?: { name: string };
    error_log?: ImportLogDebugEntry[];
    error_count: number;
    existing_rows: number;
    duplicate_count: number;
}

interface ImportLogsResponse {
    data: ImportLog[];
    current_page: number;
    last_page: number;
    total: number;
}

export const IMPORT_EVENT = 'participantes:import';

export default function ImportLogsList({
    sorteoId,
}: {
    sorteoId?: string | number | null;
}) {
    const [logs, setLogs] = useState<ImportLog[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const lastSignature = useRef<string | null>(null);
    const hasImportInProcess = logs.some((log) => log.status === 'procesando');

    useEffect(() => {
        if (!sorteoId) return;

        const fetchLogs = async () => {
            setLoading(true);
            try {
                const res = await fetch(
                    `/participantes/logs?sorteo_id=${sorteoId}`,
                );
                const json = (await res.json()) as ImportLogsResponse;
                setLogs(json.data);

                // Cambió el estado de una importación: actualizar el listado de inscriptos
                const signature = json.data
                    .map((log) => `${log.id}:${log.status}`)
                    .join();
                if (
                    lastSignature.current !== null &&
                    lastSignature.current !== signature
                ) {
                    router.reload({ only: ['participantes'] });
                }
                lastSignature.current = signature;
                setError(null);
            } catch {
                setError('No se pudieron cargar los logs.');
            } finally {
                setLoading(false);
            }
        };

        fetchLogs();

        // Solo hace falta consultar mientras haya una importación en curso
        window.addEventListener(IMPORT_EVENT, fetchLogs);
        const interval = hasImportInProcess
            ? setInterval(fetchLogs, 10000)
            : undefined;

        return () => {
            window.removeEventListener(IMPORT_EVENT, fetchLogs);
            clearInterval(interval);
        };
    }, [sorteoId, hasImportInProcess]);

    if (!sorteoId) return null;

    return (
        <PageSection
            title="Historial de Importaciones"
            description="Registro de archivos importados."
            size="full"
        >
            {error ? (
                <div className="mb-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100">
                    {error}
                </div>
            ) : null}
            <div className="rounded-md border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Fecha</TableHead>
                            <TableHead>Archivo</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead className="text-right">Filas</TableHead>
                            <TableHead className="text-right">Nuevos</TableHead>
                            <TableHead className="text-right">
                                Ya existían
                            </TableHead>
                            <TableHead className="text-right">
                                Errores
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {loading && logs.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={7}
                                    className="h-24 text-center"
                                >
                                    Cargando...
                                </TableCell>
                            </TableRow>
                        )}
                        {!loading && logs.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={7}
                                    className="h-24 text-center text-muted-foreground"
                                >
                                    No hay registros de importación.
                                </TableCell>
                            </TableRow>
                        )}
                        {logs.map((log) => {
                            const debugEntries = log.error_log ?? [];
                            const estado = badgeDeEstado(log.status);

                            return (
                                <Fragment key={log.id}>
                                    <TableRow key={log.id}>
                                        <TableCell>
                                            <div>
                                                {format(
                                                    new Date(log.created_at),
                                                    'd MMM yyyy HH:mm',
                                                    { locale: es },
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {log.user?.name ?? 'Sistema'}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span className="font-medium break-all whitespace-normal">
                                                    {log.file_name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {(
                                                        log.file_size / 1024
                                                    ).toFixed(1)}{' '}
                                                    KB
                                                </span>
                                                {log.sha256 ? (
                                                    <span
                                                        className="font-mono text-xs text-muted-foreground"
                                                        title={`SHA-256: ${log.sha256}`}
                                                    >
                                                        SHA-256{' '}
                                                        {log.sha256.slice(
                                                            0,
                                                            12,
                                                        )}
                                                        …
                                                    </span>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={estado.variant}>
                                                {estado.label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {log.total_rows.toLocaleString()}
                                        </TableCell>
                                        <TableCell className="text-right font-medium text-green-700 dark:text-green-400">
                                            {log.imported_rows.toLocaleString()}
                                        </TableCell>
                                        <TableCell className="text-right text-muted-foreground">
                                            {log.existing_rows.toLocaleString()}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {log.error_count > 0 ? (
                                                <div className="flex items-center justify-end gap-1 text-red-600 dark:text-red-400">
                                                    <AlertCircle className="h-4 w-4" />
                                                    <span>
                                                        {log.error_count}
                                                    </span>
                                                </div>
                                            ) : (
                                                <span className="text-green-600">
                                                    0
                                                </span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                    {debugEntries.length > 0 && (
                                        <TableRow key={`${log.id}-debug`}>
                                            <TableCell
                                                colSpan={7}
                                                className="bg-muted/30"
                                            >
                                                <details>
                                                    <summary className="cursor-pointer text-sm font-medium">
                                                        Ver descartes (
                                                        {log.error_count}) ·
                                                        Duplicados detectados:{' '}
                                                        {log.duplicate_count}
                                                        {log.error_count >
                                                        debugEntries.length
                                                            ? ` · Se muestran los primeros ${debugEntries.length}`
                                                            : null}
                                                    </summary>
                                                    <div className="mt-3 max-h-64 space-y-2 overflow-auto pr-2">
                                                        {debugEntries.map(
                                                            (entry, index) => (
                                                                <div
                                                                    key={`${log.id}-entry-${index}`}
                                                                    className={`rounded-md border p-2 text-sm ${
                                                                        entry.type ===
                                                                        'duplicate'
                                                                            ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100'
                                                                            : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100'
                                                                    }`}
                                                                >
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <Badge
                                                                            variant={
                                                                                entry.type ===
                                                                                'duplicate'
                                                                                    ? 'destructive'
                                                                                    : 'secondary'
                                                                            }
                                                                        >
                                                                            {
                                                                                ENTRY_LABELS[
                                                                                    entry.type ??
                                                                                        'validation'
                                                                                ]
                                                                            }
                                                                        </Badge>
                                                                        <span>
                                                                            Línea{' '}
                                                                            {entry.line ??
                                                                                '-'}
                                                                        </span>
                                                                        {entry.original_line ? (
                                                                            <span>
                                                                                Duplica
                                                                                a
                                                                                línea{' '}
                                                                                {
                                                                                    entry.original_line
                                                                                }
                                                                            </span>
                                                                        ) : null}
                                                                        {entry.match ? (
                                                                            <span>
                                                                                Match:
                                                                                DNI{' '}
                                                                                {
                                                                                    entry
                                                                                        .match
                                                                                        .dni
                                                                                }{' '}
                                                                                ·
                                                                                Cartón{' '}
                                                                                {
                                                                                    entry
                                                                                        .match
                                                                                        .carton_number
                                                                                }
                                                                            </span>
                                                                        ) : null}
                                                                    </div>
                                                                    <p className="mt-1">
                                                                        {
                                                                            entry.error
                                                                        }
                                                                    </p>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </details>
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </Fragment>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>
        </PageSection>
    );
}
