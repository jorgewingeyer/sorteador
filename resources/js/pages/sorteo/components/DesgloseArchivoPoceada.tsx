import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { participantes } from '@/routes';
import type { ArchivoPoceada } from '@/types/sorteo';
import { Link } from '@inertiajs/react';
import { AlertTriangle, ChevronRight } from 'lucide-react';
import { agruparCifras } from '../../welcome/disenos/numeros';
import {
    avisoDeDescartadosRecortados,
    avisoDeDetallesRecortados,
    avisoDeFecha,
    avisoDeTicketsDescartadosAlConfirmar,
    avisoDeTicketsFueraDePromocion,
    avisoDeTicketsQueNoParticipan,
    CAJA_AVISO,
    CAJA_NO_PARTICIPAN,
    contadoresDeArchivo,
    contar,
    erroresPorMotivo,
    estadoDeArchivo,
    estadoDeSusTickets,
    fechaDeVentaTexto,
    juegaSoloEnLaFinal,
    lineasConProblemas,
    motivoDelFallo,
    noParticipa,
    remedioDeDiasSinDiaria,
    shaAbreviado,
    ticketsDescartadosAlConfirmar,
    ticketsFueraDePromocion,
    ticketsQueNoParticipan,
    ticketsSoloEnLaFinal,
    TONO_NO_PARTICIPAN,
} from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';

const fechaYHora = (iso: string) =>
    new Date(iso).toLocaleString('es-AR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });

interface CargaPoceadaProps {
    sorteoId: number;
    archivo: ArchivoPoceada;
    ocupado: boolean;
    onConfirmar: () => void;
    onDescartar: () => void;
}

/** Una carga de la lista: sus datos, su estado, el desglose y los botones Confirmar y Descartar. */
export default function CargaPoceada({
    sorteoId,
    archivo,
    ocupado,
    onConfirmar,
    onDescartar,
}: CargaPoceadaProps) {
    const estado = estadoDeArchivo(archivo);
    const fallo = motivoDelFallo(archivo);
    const porConfirmar = archivo.status === 'por_confirmar';
    const descartada = archivo.status === 'descartada';
    const terminada = archivo.status === 'completada' || descartada;
    const estadoDeTickets = estadoDeSusTickets(archivo);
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
                <div className="max-w-md space-y-1 text-sm sm:text-right">
                    <div
                        className={cn('font-medium', TONO_CLASES[estado.tono])}
                    >
                        {estado.texto}
                    </div>
                    {fallo && (
                        <p className="break-words text-muted-foreground">
                            {fallo}
                        </p>
                    )}
                </div>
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
                        <DesgloseArchivoPoceada
                            sorteoId={sorteoId}
                            archivo={archivo}
                        />
                    </CollapsibleContent>
                </Collapsible>
            ) : (
                <DesgloseArchivoPoceada sorteoId={sorteoId} archivo={archivo} />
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
                        {estadoDeTickets && (
                            <Button size="sm" variant="ghost" asChild>
                                <Link
                                    href={participantes.url({
                                        query: {
                                            sorteo_id: sorteoId,
                                            estado: estadoDeTickets,
                                            archivo: archivo.id,
                                        },
                                    })}
                                >
                                    Ver sus tickets
                                </Link>
                            </Button>
                        )}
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

/**
 * Contadores, tickets por fecha de venta, tickets descartados al confirmar y líneas con problemas de una
 * carga.
 */
function DesgloseArchivoPoceada({
    sorteoId,
    archivo,
}: {
    sorteoId: number;
    archivo: ArchivoPoceada;
}) {
    const porConfirmar = archivo.status === 'por_confirmar';
    const descartada = archivo.status === 'descartada';
    const motivos = erroresPorMotivo(archivo.resumen);
    const soloEnLaFinal = ticketsSoloEnLaFinal(archivo.fechas);
    const noParticipan = ticketsQueNoParticipan(archivo.fechas);
    const fuera = ticketsFueraDePromocion(archivo.fechas);
    const descartadosAlConfirmar = ticketsDescartadosAlConfirmar(
        archivo.fechas,
    );
    const descartadosRecortados = avisoDeDescartadosRecortados(archivo);
    const lineas = lineasConProblemas(archivo);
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

            {porConfirmar && noParticipan > 0 && (
                <div
                    className={cn(CAJA_NO_PARTICIPAN, 'flex gap-3')}
                    role="note"
                >
                    <AlertTriangle
                        className={cn(
                            'mt-0.5 size-4 shrink-0',
                            TONO_NO_PARTICIPAN,
                        )}
                    />
                    <span>
                        <strong className={TONO_NO_PARTICIPAN}>
                            {avisoDeTicketsQueNoParticipan(noParticipan)}
                        </strong>{' '}
                        {remedioDeDiasSinDiaria(archivo.fechas)}
                        {soloEnLaFinal === 0 &&
                            ' Revisa la tabla antes de confirmar.'}
                    </span>
                </div>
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
                            {contar(soloEnLaFinal, 'ticket es', 'tickets son')}{' '}
                            de diarias ya sorteadas.
                        </strong>{' '}
                        Al confirmar eliges si juegan solo en la final o se
                        descartan. Revisa la tabla antes de confirmar.
                    </span>
                </div>
            )}

            {archivo.sin_localidad.tickets > 0 && (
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
                                archivo.sin_localidad.tickets,
                                'ticket no tiene',
                                'tickets no tienen',
                            )}{' '}
                            localidad:
                        </strong>{' '}
                        {contar(
                            archivo.sin_localidad.puntos,
                            'punto de venta no figura',
                            'puntos de venta no figuran',
                        )}{' '}
                        en el catálogo de agencias (
                        {archivo.sin_localidad.detalle
                            .map(
                                (punto) =>
                                    `Ag. ${String(punto.agencia).padStart(3, '0')} Sub. ${String(punto.subagencia).padStart(2, '0')}`,
                            )
                            .join(', ')}
                        {archivo.sin_localidad.puntos >
                        archivo.sin_localidad.detalle.length
                            ? ' y otros'
                            : ''}
                        ). Actualiza las agencias; si siguen sin figurar, los
                        tickets juegan igual, sin localidad.
                    </span>
                </div>
            )}

            {porConfirmar && fuera > 0 && (
                <p className="text-sm text-muted-foreground">
                    {avisoDeTicketsFueraDePromocion(fuera)}
                </p>
            )}

            {!porConfirmar && descartadosAlConfirmar > 0 && (
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">
                        {avisoDeTicketsDescartadosAlConfirmar(
                            descartadosAlConfirmar,
                        )}
                    </p>
                    <Collapsible>
                        <CollapsibleTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                className="group -ml-3"
                            >
                                <ChevronRight className="transition-transform group-data-[state=open]:rotate-90" />
                                {`Ver los tickets descartados (${descartadosAlConfirmar.toLocaleString('es-AR')})`}
                            </Button>
                        </CollapsibleTrigger>
                        <CollapsibleContent className="space-y-2 pt-2">
                            {descartadosRecortados && (
                                <p className="text-sm text-muted-foreground">
                                    {descartadosRecortados}{' '}
                                    <Link
                                        className="underline underline-offset-4"
                                        href={participantes.url({
                                            query: {
                                                sorteo_id: sorteoId,
                                                estado: 'descartados',
                                                archivo: archivo.id,
                                            },
                                        })}
                                    >
                                        Verlos todos en el listado de tickets
                                    </Link>
                                </p>
                            )}
                            <ul className="max-h-64 divide-y overflow-y-auto rounded-md border text-sm">
                                {archivo.descartados_al_confirmar.map(
                                    (descartado) => (
                                        <li
                                            key={descartado.ticket}
                                            className="flex flex-wrap gap-x-4 px-3 py-1.5"
                                        >
                                            <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                                                Línea{' '}
                                                {descartado.linea.toLocaleString(
                                                    'es-AR',
                                                )}
                                            </span>
                                            <span className="font-mono tabular-nums">
                                                {agruparCifras(
                                                    descartado.ticket,
                                                ).join(' ')}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">
                                                Vendido el{' '}
                                                {fechaDeVentaTexto(
                                                    descartado.fecha,
                                                )}
                                            </span>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </CollapsibleContent>
                    </Collapsible>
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
                                const afuera = noParticipa(fecha);
                                const alerta =
                                    afuera ||
                                    (porConfirmar && juegaSoloEnLaFinal(fecha));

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
                                                    fecha.descartados &&
                                                        'text-muted-foreground',
                                                    alerta && 'font-medium',
                                                    alerta &&
                                                        (afuera
                                                            ? TONO_NO_PARTICIPAN
                                                            : TONO_CLASES.falta),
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

            {lineas.length > 0 && (
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="group -ml-3"
                        >
                            <ChevronRight className="transition-transform group-data-[state=open]:rotate-90" />
                            {`Ver las líneas con problemas (${lineas.length.toLocaleString('es-AR')})`}
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="space-y-2 pt-2">
                        {recortados && (
                            <p className="text-sm text-muted-foreground">
                                {recortados}
                            </p>
                        )}
                        <ul className="max-h-64 divide-y overflow-y-auto rounded-md border text-sm">
                            {lineas.map((problema, indice) => (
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
