import PageSection from '@/components/PageSection';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
import type {
    EstadoDeTicketsPoceada,
    ListadoTicketsPoceada,
    TicketPoceadaListado,
} from '@/types/sorteo';
import { router } from '@inertiajs/react';
import { Trophy } from 'lucide-react';
import { useState } from 'react';
import { fechaDeVentaTexto } from '../../sorteo/utils/archivos-poceada';
import { TONO_CLASES } from '../../sorteo/utils/pasos';
import { fechaDeVenta } from '../../sorteo/utils/ticket-poceada';
import { agruparCifras } from '../../welcome/disenos/numeros';
import {
    apuestasTexto,
    dondeJuegaTexto,
    ESTADOS_DE_TICKETS,
    explicacionDelEstado,
    importeTexto,
    totalDelListado,
} from '../utils/tickets-poceada';

const TODOS = 'todos';

interface TicketsPoceadaListProps {
    sorteoId: number;
    listado: ListadoTicketsPoceada;
}

/**
 * Tickets de un sorteo Estímulo Poceada: los incorporados, los de un archivo por confirmar o los descartados
 * al confirmar, con filtros por archivo, fecha de venta y número de ticket. Los filtros viajan en la URL.
 */
export default function TicketsPoceadaList({
    sorteoId,
    listado,
}: TicketsPoceadaListProps) {
    const { filtros, meta } = listado;
    const [ticket, setTicket] = useState(filtros.ticket ?? '');

    const filtrar = (
        cambios: Partial<{
            estado: EstadoDeTicketsPoceada;
            archivo: number | null;
            fecha: string | null;
            ticket: string | null;
            page: number;
        }>,
    ) => {
        const nuevos = { ...filtros, page: 1, ...cambios };

        router.get(
            participantes.url(),
            {
                sorteo_id: sorteoId,
                estado: nuevos.estado,
                archivo: nuevos.archivo ?? undefined,
                fecha: nuevos.fecha ?? undefined,
                ticket: nuevos.ticket || undefined,
                page: nuevos.page > 1 ? nuevos.page : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const buscar = () => filtrar({ ticket: ticket.trim() || null });
    const descartados = filtros.estado === 'descartados';

    return (
        <PageSection
            title="Tickets"
            description="Tickets de los archivos de la Poceada, ordenados por número."
            size="full"
        >
            <div className="space-y-4">
                <div className="flex flex-col gap-2 lg:flex-row lg:flex-wrap">
                    <Select
                        value={filtros.estado}
                        onValueChange={(estado) =>
                            filtrar({
                                estado: estado as EstadoDeTicketsPoceada,
                                archivo: null,
                                fecha: null,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full lg:w-60"
                            aria-label="Qué tickets mostrar"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {ESTADOS_DE_TICKETS.map(({ valor, etiqueta }) => (
                                <SelectItem key={valor} value={valor}>
                                    {etiqueta}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filtros.archivo === null
                                ? TODOS
                                : String(filtros.archivo)
                        }
                        onValueChange={(archivo) =>
                            filtrar({
                                archivo:
                                    archivo === TODOS ? null : Number(archivo),
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full lg:w-64"
                            aria-label="Filtrar por archivo"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={TODOS}>
                                Todos los archivos
                            </SelectItem>
                            {listado.archivos.map((archivo) => (
                                <SelectItem
                                    key={archivo.id}
                                    value={String(archivo.id)}
                                >
                                    {archivo.nombre}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filtros.fecha ?? TODOS}
                        onValueChange={(fecha) =>
                            filtrar({ fecha: fecha === TODOS ? null : fecha })
                        }
                    >
                        <SelectTrigger
                            className="w-full lg:w-48"
                            aria-label="Filtrar por fecha de venta"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={TODOS}>
                                Todas las fechas
                            </SelectItem>
                            {listado.fechas.map((fecha) => (
                                <SelectItem key={fecha} value={fecha}>
                                    {fechaDeVentaTexto(fecha)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <div className="flex gap-2">
                        <Input
                            aria-label="Número de ticket"
                            placeholder="Número de ticket"
                            inputMode="numeric"
                            value={ticket}
                            onChange={(evento) =>
                                setTicket(evento.target.value)
                            }
                            onKeyDown={(evento) =>
                                evento.key === 'Enter' && buscar()
                            }
                            className="w-full lg:w-56"
                        />
                        <Button variant="secondary" onClick={buscar}>
                            Buscar
                        </Button>
                        {filtros.ticket && (
                            <Button
                                variant="ghost"
                                onClick={() => {
                                    setTicket('');
                                    filtrar({ ticket: null });
                                }}
                            >
                                Limpiar
                            </Button>
                        )}
                    </div>
                </div>

                <div className="space-y-1 text-sm">
                    <p className="font-medium">
                        {totalDelListado(filtros.estado, meta.total)}
                    </p>
                    <p className="text-muted-foreground">
                        {explicacionDelEstado(filtros.estado)}
                    </p>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="px-3">Ticket</TableHead>
                                <TableHead className="px-3">
                                    Fecha de venta
                                </TableHead>
                                {!descartados && (
                                    <TableHead className="px-3">
                                        {filtros.estado === 'por_confirmar'
                                            ? 'Dónde jugará'
                                            : 'Dónde juega'}
                                    </TableHead>
                                )}
                                <TableHead className="px-3">
                                    Punto de venta
                                </TableHead>
                                <TableHead className="px-3 text-right">
                                    Importe
                                </TableHead>
                                <TableHead className="px-3">Archivo</TableHead>
                                {!descartados && (
                                    <TableHead className="px-3">
                                        Ganador
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {listado.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={descartados ? 5 : 7}
                                        className="h-24 text-center text-muted-foreground"
                                    >
                                        No hay tickets con estos filtros.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                listado.data.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="px-3 font-mono tabular-nums">
                                            {agruparCifras(item.ticket).join(
                                                ' ',
                                            )}
                                            {item.reimpreso && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2 font-sans"
                                                >
                                                    Reimpreso
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell className="px-3 tabular-nums">
                                            {fechaDeVenta(item.vendido_en)}
                                        </TableCell>
                                        {!descartados && (
                                            <TableCell className="px-3">
                                                {item.donde_juega && (
                                                    <DondeJuega
                                                        donde={item.donde_juega}
                                                    />
                                                )}
                                            </TableCell>
                                        )}
                                        <TableCell className="px-3">
                                            {item.punto_venta}
                                            <span className="block font-medium">
                                                {item.localidad ?? (
                                                    <span className="font-normal text-muted-foreground">
                                                        Sin localidad
                                                    </span>
                                                )}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                Terminal {item.terminal}
                                            </span>
                                        </TableCell>
                                        <TableCell className="px-3 text-right tabular-nums">
                                            {importeTexto(
                                                item.importe_centavos,
                                            )}
                                            <span className="block text-xs text-muted-foreground">
                                                {apuestasTexto(
                                                    item.cantidad_apuestas,
                                                )}
                                            </span>
                                        </TableCell>
                                        <TableCell className="px-3">
                                            <span className="break-all">
                                                {item.archivo}
                                            </span>
                                            <span className="block text-xs text-muted-foreground tabular-nums">
                                                Línea{' '}
                                                {item.linea.toLocaleString(
                                                    'es-AR',
                                                )}
                                            </span>
                                        </TableCell>
                                        {!descartados && (
                                            <TableCell className="px-3">
                                                {item.ganador_en.length > 0 && (
                                                    <Badge
                                                        variant="secondary"
                                                        className="bg-green-100 whitespace-normal text-green-800 dark:bg-green-900/40 dark:text-green-200"
                                                    >
                                                        <Trophy />
                                                        {item.ganador_en.join(
                                                            ', ',
                                                        )}
                                                    </Badge>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>

                {meta.last_page > 1 && (
                    <Pagination>
                        <PaginationContent>
                            <PaginationItem>
                                <PaginationPrevious
                                    disabled={meta.current_page <= 1}
                                    onClick={() =>
                                        filtrar({
                                            page: meta.current_page - 1,
                                        })
                                    }
                                />
                            </PaginationItem>
                            <PaginationItem>
                                <span className="px-4 text-sm text-muted-foreground">
                                    Página{' '}
                                    {meta.current_page.toLocaleString('es-AR')}{' '}
                                    de {meta.last_page.toLocaleString('es-AR')}
                                </span>
                            </PaginationItem>
                            <PaginationItem>
                                <PaginationNext
                                    disabled={
                                        meta.current_page >= meta.last_page
                                    }
                                    onClick={() =>
                                        filtrar({
                                            page: meta.current_page + 1,
                                        })
                                    }
                                />
                            </PaginationItem>
                        </PaginationContent>
                    </Pagination>
                )}
            </div>
        </PageSection>
    );
}

function DondeJuega({
    donde,
}: {
    donde: NonNullable<TicketPoceadaListado['donde_juega']>;
}) {
    const { texto, detalle, tono } = dondeJuegaTexto(donde);

    return (
        <>
            <span className={cn('font-medium', TONO_CLASES[tono])}>
                {texto}
            </span>
            {detalle && (
                <span className="block text-xs text-muted-foreground">
                    {detalle}
                </span>
            )}
        </>
    );
}
