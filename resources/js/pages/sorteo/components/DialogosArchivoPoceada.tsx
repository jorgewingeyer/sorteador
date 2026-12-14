import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { ArchivoPoceada } from '@/types/sorteo';
import { AlertTriangle } from 'lucide-react';
import {
    avisoDeTicketsFueraDePromocion,
    avisoDeTicketsQueNoParticipan,
    CAJA_AVISO,
    CAJA_NO_PARTICIPAN,
    consecuenciaDeDescartar,
    contar,
    dondeJuega,
    fechaDeVentaTexto,
    juegaSoloEnLaFinal,
    noParticipa,
    queHaceConfirmar,
    remedioDeDiasSinDiaria,
    ticketsFueraDePromocion,
    ticketsQueNoParticipan,
    ticketsSoloEnLaFinal,
    TONO_NO_PARTICIPAN,
} from '../utils/archivos-poceada';
import { TONO_CLASES } from '../utils/pasos';

export type AccionSobreArchivo = 'confirmar' | 'descartar';

interface DialogoArchivoPoceadaProps {
    accion: AccionSobreArchivo | null;
    /** La versión más reciente de la carga; `null` cierra el diálogo. */
    archivo: ArchivoPoceada | null;
    enviando: boolean;
    /** Motivo con el que el servidor rechazó la acción. */
    error: string | null;
    onCancelar: () => void;
    onAceptar: () => void;
}

/**
 * Pide confirmar o descartar una carga. Como un AlertDialog: espera una respuesta, no se cierra al
 * hacer clic afuera y, si el servidor rechaza la acción, queda abierto con el motivo.
 */
export default function DialogoArchivoPoceada({
    accion,
    archivo,
    enviando,
    error,
    onCancelar,
    onAceptar,
}: DialogoArchivoPoceadaProps) {
    const abierto = accion !== null && archivo !== null;

    return (
        <Dialog
            open={abierto}
            onOpenChange={(sigueAbierto) => !sigueAbierto && onCancelar()}
        >
            <DialogContent
                role="alertdialog"
                onInteractOutside={(evento) => evento.preventDefault()}
                className="max-h-[95vh] overflow-y-auto"
            >
                {abierto && accion === 'confirmar' && (
                    <ConfirmarArchivo archivo={archivo} />
                )}
                {abierto && accion === 'descartar' && (
                    <DescartarArchivo archivo={archivo} />
                )}

                {error && (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={enviando}
                        onClick={onCancelar}
                    >
                        Cancelar
                    </Button>
                    {accion === 'descartar' ? (
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={enviando}
                            onClick={onAceptar}
                        >
                            {enviando ? 'Descartando...' : 'Descartar archivo'}
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            disabled={enviando}
                            onClick={onAceptar}
                        >
                            {enviando ? 'Confirmando...' : 'Confirmar archivo'}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Repite lo esencial del desglose, para confirmar con eso a la vista. */
function ConfirmarArchivo({ archivo }: { archivo: ArchivoPoceada }) {
    const soloEnLaFinal = ticketsSoloEnLaFinal(archivo.fechas);
    const noParticipan = ticketsQueNoParticipan(archivo.fechas);
    const fuera = ticketsFueraDePromocion(archivo.fechas);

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
                        const afuera = noParticipa(fecha);
                        const alerta = afuera || juegaSoloEnLaFinal(fecha);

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
                                        alerta &&
                                            (afuera
                                                ? TONO_NO_PARTICIPAN
                                                : TONO_CLASES.falta),
                                    )}
                                >
                                    {dondeJuega(fecha)}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}

            {noParticipan > 0 && (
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
                    </span>
                </div>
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
                        solo en la final: la diaria de su fecha de venta ya se
                        sorteó.
                    </span>
                </div>
            )}

            {fuera > 0 && (
                <p className="text-sm text-muted-foreground">
                    {avisoDeTicketsFueraDePromocion(fuera)}
                </p>
            )}

            <p className="text-sm text-muted-foreground">
                {queHaceConfirmar(noParticipan + fuera)}
            </p>
        </>
    );
}

function DescartarArchivo({ archivo }: { archivo: ArchivoPoceada }) {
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
        </>
    );
}
