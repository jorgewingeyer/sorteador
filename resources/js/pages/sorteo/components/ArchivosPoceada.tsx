import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import importacionesRoutes from '@/routes/importaciones';
import sorteoRoutes from '@/routes/sorteo';
import type { ArchivoPoceada, SorteoItem } from '@/types/sorteo';
import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronRight,
    FileText,
    X,
} from 'lucide-react';
import { useState } from 'react';
import {
    avisoDeDetallesRecortados,
    avisoDeFecha,
    consecuenciaDeDescartar,
    contadoresDeArchivo,
    contar,
    dondeJuega,
    erroresPorMotivo,
    estadoDeArchivo,
    fechaDeVentaTexto,
    hayArchivoSinTerminar,
    juegaSoloEnLaFinal,
    problemaDelArchivo,
    shaAbreviado,
    tamanoMaximo,
    ticketsSoloEnLaFinal,
} from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';

interface ArchivosPoceadaProps {
    sorteo: SorteoItem;
    archivos: ArchivoPoceada[];
    maxUploadKb: number;
}

type TipoDeAccion = 'confirmar' | 'descartar';

const CAJA_AVISO =
    'rounded-lg border border-amber-600/50 bg-amber-50 px-4 py-3 text-sm dark:bg-amber-950/30';

const fechaYHora = (iso: string) =>
    new Date(iso).toLocaleString('es-AR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });

/**
 * Archivos de tickets de un sorteo Estímulo Poceada: subida, desglose de cada carga y su
 * confirmación o descarte. Los tickets de una carga participan recién cuando se confirma.
 */
export default function ArchivosPoceada({
    sorteo,
    archivos,
    maxUploadKb,
}: ArchivosPoceadaProps) {
    const [accion, setAccion] = useState<{
        tipo: TipoDeAccion;
        id: number;
    } | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [mensaje, setMensaje] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    // El diálogo muestra siempre la versión más reciente de la carga
    const archivoDeLaAccion = accion
        ? (archivos.find((archivo) => archivo.id === accion.id) ?? null)
        : null;

    const confirmados = archivos
        .filter((archivo) => archivo.status === 'completada')
        .reduce((total, archivo) => total + (archivo.resumen.tickets ?? 0), 0);

    const abrir = (tipo: TipoDeAccion, archivo: ArchivoPoceada) => {
        setMensaje(null);
        setError(null);
        setAccion({ tipo, id: archivo.id });
    };

    const cerrar = () => {
        if (!enviando) {
            setAccion(null);
        }
    };

    const ejecutar = () => {
        if (!accion) {
            return;
        }

        const { tipo, id } = accion;
        const ruta =
            tipo === 'confirmar'
                ? importacionesRoutes.confirmar
                : importacionesRoutes.descartar;

        setEnviando(true);
        router.post(
            ruta.url({ importLog: id }),
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setMensaje(
                        tipo === 'confirmar'
                            ? 'Archivo confirmado.'
                            : 'Archivo descartado.',
                    ),
                onError: (errores) =>
                    setError(
                        errores.error ??
                            (tipo === 'confirmar'
                                ? 'No se pudo confirmar el archivo.'
                                : 'No se pudo descartar el archivo.'),
                    ),
                onFinish: () => {
                    setEnviando(false);
                    setAccion(null);
                },
            },
        );
    };

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        Archivos de la Poceada
                    </h2>
                    {confirmados > 0 && (
                        <span
                            className={cn(
                                'text-sm font-medium',
                                TONO_CLASES.listo,
                            )}
                        >
                            {contar(
                                confirmados,
                                'ticket confirmado',
                                'tickets confirmados',
                            )}
                        </span>
                    )}
                </div>

                {mensaje && (
                    <Alert
                        role="status"
                        className="border-green-500/50 bg-green-50 text-green-900 dark:bg-green-900/20 dark:text-green-100"
                    >
                        <CheckCircle2 className="size-4 text-green-600 dark:text-green-400" />
                        <AlertDescription className="text-current">
                            {mensaje}
                        </AlertDescription>
                    </Alert>
                )}
                {error && (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <SubirArchivo
                    sorteoId={sorteo.id}
                    maxUploadKb={maxUploadKb}
                    bloqueado={hayArchivoSinTerminar(archivos)}
                    onSubido={() => {
                        setError(null);
                        setMensaje('Archivo recibido: se está procesando.');
                    }}
                />
                <p className="text-sm text-muted-foreground">
                    Sube un archivo por día. Cuando termina de procesarse,
                    revisa el desglose y confírmalo: recién entonces sus tickets
                    participan y las listas se preparan solas.
                </p>

                {archivos.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay archivos cargados.
                    </p>
                ) : (
                    <ul className="space-y-4">
                        {archivos.map((archivo) => (
                            <Carga
                                key={archivo.id}
                                archivo={archivo}
                                ocupado={enviando}
                                onConfirmar={() => abrir('confirmar', archivo)}
                                onDescartar={() => abrir('descartar', archivo)}
                            />
                        ))}
                    </ul>
                )}
            </CardContent>

            <Dialog
                open={archivoDeLaAccion !== null}
                onOpenChange={(abierto) => !abierto && cerrar()}
            >
                {/* Como un AlertDialog: pide una respuesta y no se cierra al hacer clic afuera */}
                <DialogContent
                    role="alertdialog"
                    onInteractOutside={(evento) => evento.preventDefault()}
                    className="max-h-[95vh] overflow-y-auto"
                >
                    {archivoDeLaAccion && accion?.tipo === 'confirmar' && (
                        <ConfirmarArchivo
                            archivo={archivoDeLaAccion}
                            enviando={enviando}
                            onCancelar={cerrar}
                            onAceptar={ejecutar}
                        />
                    )}
                    {archivoDeLaAccion && accion?.tipo === 'descartar' && (
                        <DescartarArchivo
                            archivo={archivoDeLaAccion}
                            enviando={enviando}
                            onCancelar={cerrar}
                            onAceptar={ejecutar}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </Card>
    );
}

interface SubirArchivoProps {
    sorteoId: number;
    maxUploadKb: number;
    /** Hay un archivo en proceso o por confirmar: no se puede subir otro. */
    bloqueado: boolean;
    onSubido: () => void;
}

function SubirArchivo({
    sorteoId,
    maxUploadKb,
    bloqueado,
    onSubido,
}: SubirArchivoProps) {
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

interface CargaProps {
    archivo: ArchivoPoceada;
    ocupado: boolean;
    onConfirmar: () => void;
    onDescartar: () => void;
}

function Carga({ archivo, ocupado, onConfirmar, onDescartar }: CargaProps) {
    const estado = estadoDeArchivo(archivo);
    const porConfirmar = archivo.status === 'por_confirmar';
    const descartada = archivo.status === 'descartada';
    const terminada = archivo.status === 'completada' || descartada;
    const avance =
        archivo.total_rows > 0
            ? Math.floor((archivo.procesadas / archivo.total_rows) * 100)
            : 0;

    return (
        <li className="space-y-3 border-t pt-4 first:border-t-0 first:pt-0">
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-1">
                <div className="min-w-0 space-y-1">
                    <div className="font-medium break-all">
                        {archivo.file_name}
                    </div>
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
                        <span>
                            {fechaYHora(archivo.created_at)}
                            {archivo.usuario && `, ${archivo.usuario}`}
                        </span>
                        <span>
                            SHA-256{' '}
                            <code
                                className="font-mono"
                                title={archivo.sha256 ?? undefined}
                            >
                                {shaAbreviado(archivo.sha256)}
                            </code>
                        </span>
                    </div>
                </div>
                <span
                    className={cn(
                        'text-sm font-medium',
                        TONO_CLASES[estado.tono],
                    )}
                >
                    {estado.texto}
                </span>
            </div>

            {archivo.status === 'procesando' && (
                <div
                    role="progressbar"
                    aria-label={`Procesamiento de ${archivo.file_name}`}
                    aria-valuenow={avance}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full bg-blue-500 transition-all"
                        style={{ width: `${avance}%` }}
                    />
                </div>
            )}

            {terminada ? (
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="group -ml-3"
                        >
                            <ChevronRight className="transition-transform group-data-[state=open]:rotate-90" />
                            Ver el desglose
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="space-y-3 pt-2">
                        <Desglose archivo={archivo} />
                    </CollapsibleContent>
                </Collapsible>
            ) : (
                <Desglose archivo={archivo} />
            )}

            {!descartada && (
                <div className="space-y-2">
                    <div className="flex flex-wrap gap-2">
                        {porConfirmar && (
                            <Button
                                size="sm"
                                disabled={!archivo.puede_confirmar || ocupado}
                                onClick={onConfirmar}
                            >
                                Confirmar
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!archivo.puede_descartar || ocupado}
                            onClick={onDescartar}
                        >
                            Descartar
                        </Button>
                    </div>
                    {porConfirmar &&
                        !archivo.puede_confirmar &&
                        archivo.motivo_no_confirmar && (
                            <p className="text-sm text-muted-foreground">
                                {archivo.motivo_no_confirmar}
                            </p>
                        )}
                    {!archivo.puede_descartar &&
                        archivo.motivo_no_descartar && (
                            <p className="text-sm text-muted-foreground">
                                {archivo.motivo_no_descartar}
                            </p>
                        )}
                </div>
            )}
        </li>
    );
}

/** Contadores, tickets por fecha de venta y líneas con problemas de una carga. */
function Desglose({ archivo }: { archivo: ArchivoPoceada }) {
    const porConfirmar = archivo.status === 'por_confirmar';
    const descartada = archivo.status === 'descartada';
    const motivos = erroresPorMotivo(archivo.resumen);
    const soloEnLaFinal = ticketsSoloEnLaFinal(archivo.fechas);
    const recortados = avisoDeDetallesRecortados(archivo);

    return (
        <>
            <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-4">
                {contadoresDeArchivo(archivo).map((contador) => (
                    <div key={contador.etiqueta}>
                        <dt className="text-muted-foreground">
                            {contador.etiqueta}
                        </dt>
                        <dd
                            className={cn(
                                'font-semibold tabular-nums',
                                contador.destacado && TONO_CLASES.falta,
                            )}
                        >
                            {contador.valor.toLocaleString('es-AR')}
                        </dd>
                    </div>
                ))}
            </dl>

            {motivos.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    Líneas con error por motivo:{' '}
                    {motivos
                        .map(
                            ({ motivo, cantidad }) =>
                                `${motivo}, ${cantidad.toLocaleString('es-AR')}`,
                        )
                        .join('; ')}
                    .
                </p>
            )}

            {porConfirmar && soloEnLaFinal > 0 && (
                <div className={cn(CAJA_AVISO, 'flex gap-3')} role="note">
                    <AlertTriangle
                        className={cn(
                            'mt-0.5 size-4 shrink-0',
                            TONO_CLASES.falta,
                        )}
                    />
                    <span>
                        <strong className={TONO_CLASES.falta}>
                            {contar(
                                soloEnLaFinal,
                                'ticket juega',
                                'tickets juegan',
                            )}{' '}
                            solo en la final.
                        </strong>{' '}
                        No hay una diaria pendiente para su fecha de venta.
                        Revisa la tabla antes de confirmar.
                    </span>
                </div>
            )}

            {archivo.fechas.length > 0 && (
                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="px-3">
                                    Fecha de venta
                                </TableHead>
                                <TableHead className="px-3 text-right">
                                    Tickets
                                </TableHead>
                                {!descartada && (
                                    <TableHead className="px-3">
                                        Dónde juega
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {archivo.fechas.map((fecha) => {
                                const alerta =
                                    porConfirmar && juegaSoloEnLaFinal(fecha);

                                return (
                                    <TableRow key={fecha.fecha}>
                                        <TableCell className="px-3 tabular-nums">
                                            {fechaDeVentaTexto(fecha.fecha)}
                                        </TableCell>
                                        <TableCell className="px-3 text-right tabular-nums">
                                            {fecha.tickets.toLocaleString(
                                                'es-AR',
                                            )}
                                        </TableCell>
                                        {!descartada && (
                                            <TableCell
                                                className={cn(
                                                    'px-3 whitespace-normal',
                                                    alerta && 'font-medium',
                                                    alerta && TONO_CLASES.falta,
                                                )}
                                            >
                                                {alerta && (
                                                    <AlertTriangle className="mr-1.5 inline size-4 align-text-bottom" />
                                                )}
                                                {avisoDeFecha(
                                                    fecha,
                                                    porConfirmar,
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>
            )}

            {archivo.errores.length > 0 && (
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="group -ml-3"
                        >
                            <ChevronRight className="transition-transform group-data-[state=open]:rotate-90" />
                            {`Ver las líneas con problemas (${archivo.errores.length.toLocaleString('es-AR')})`}
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="space-y-2 pt-2">
                        {recortados && (
                            <p className="text-sm text-muted-foreground">
                                {recortados}
                            </p>
                        )}
                        <ul className="max-h-64 divide-y overflow-y-auto rounded-md border text-sm">
                            {archivo.errores.map((problema, indice) => (
                                <li
                                    key={`${problema.line}-${indice}`}
                                    className="flex gap-3 px-3 py-1.5"
                                >
                                    <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                                        Línea{' '}
                                        {problema.line.toLocaleString('es-AR')}
                                    </span>
                                    <span>{problema.error}</span>
                                </li>
                            ))}
                        </ul>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </>
    );
}

interface DialogoProps {
    archivo: ArchivoPoceada;
    enviando: boolean;
    onCancelar: () => void;
    onAceptar: () => void;
}

/** Repite lo esencial del desglose, para confirmar con eso a la vista. */
function ConfirmarArchivo({
    archivo,
    enviando,
    onCancelar,
    onAceptar,
}: DialogoProps) {
    const soloEnLaFinal = ticketsSoloEnLaFinal(archivo.fechas);

    return (
        <>
            <DialogHeader>
                <DialogTitle>¿Confirmar el archivo?</DialogTitle>
                <DialogDescription className="break-all">
                    {archivo.file_name}:{' '}
                    {contar(archivo.resumen.tickets ?? 0, 'ticket', 'tickets')}{' '}
                    en total.
                </DialogDescription>
            </DialogHeader>

            {archivo.fechas.length > 0 && (
                <ul className="divide-y rounded-md border text-sm">
                    {archivo.fechas.map((fecha) => {
                        const alerta = juegaSoloEnLaFinal(fecha);

                        return (
                            <li
                                key={fecha.fecha}
                                className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-3 py-2"
                            >
                                <span>
                                    <span className="font-medium tabular-nums">
                                        {fechaDeVentaTexto(fecha.fecha)}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {', '}
                                        {contar(
                                            fecha.tickets,
                                            'ticket',
                                            'tickets',
                                        )}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        alerta && 'font-semibold',
                                        alerta && TONO_CLASES.falta,
                                    )}
                                >
                                    {dondeJuega(fecha)}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}

            {soloEnLaFinal > 0 && (
                <div className={cn(CAJA_AVISO, 'flex gap-3')} role="note">
                    <AlertTriangle
                        className={cn(
                            'mt-0.5 size-4 shrink-0',
                            TONO_CLASES.falta,
                        )}
                    />
                    <span>
                        {contar(
                            soloEnLaFinal,
                            'ticket juega',
                            'tickets juegan',
                        )}{' '}
                        solo en la final: no hay una diaria pendiente para su
                        fecha de venta.
                    </span>
                </div>
            )}

            <p className="text-sm text-muted-foreground">
                Al confirmar, los tickets pasan a participar y las listas de las
                instancias afectadas se vuelven a armar solas.
            </p>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={enviando}
                    onClick={onCancelar}
                >
                    Cancelar
                </Button>
                <Button type="button" disabled={enviando} onClick={onAceptar}>
                    {enviando ? 'Confirmando...' : 'Confirmar archivo'}
                </Button>
            </DialogFooter>
        </>
    );
}

function DescartarArchivo({
    archivo,
    enviando,
    onCancelar,
    onAceptar,
}: DialogoProps) {
    return (
        <>
            <DialogHeader>
                <DialogTitle>¿Descartar el archivo?</DialogTitle>
                <DialogDescription className="break-all">
                    {archivo.file_name}
                </DialogDescription>
            </DialogHeader>

            <Alert className="border-destructive/40 bg-destructive/5 text-destructive dark:border-destructive/30 dark:bg-destructive/10">
                <AlertTriangle className="size-4" />
                <AlertDescription className="text-current">
                    {consecuenciaDeDescartar(archivo)} El registro del archivo y
                    su SHA-256 quedan guardados, y después puedes volver a
                    subirlo corregido.
                </AlertDescription>
            </Alert>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={enviando}
                    onClick={onCancelar}
                >
                    Cancelar
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    disabled={enviando}
                    onClick={onAceptar}
                >
                    {enviando ? 'Descartando...' : 'Descartar archivo'}
                </Button>
            </DialogFooter>
        </>
    );
}
